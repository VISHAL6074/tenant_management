<?php
/**
 * admin/tenant_management/ajax/renter_api.php
 * Subscriber-Isolated Renter CRUD, Document Uploads, Profile Inspector & Room Allocations API.
 */

require_once __DIR__ . '/../../../db_connect.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../migrations/schema.php';
require_once __DIR__ . '/../includes/uploads.php';
require_once __DIR__ . '/../includes/allocation_helpers.php';

global $pdo;
tm_init_schema($pdo);
tm_enforce_post_csrf(true);
$subscriberId = tm_resolve_subscriber_id($pdo, true);
if (!$subscriberId) {
    tm_json(['ok' => false, 'error' => 'Select a Tenant subscriber first.'], 400);
}

$action = (string)($_REQUEST['action'] ?? 'list_renters');

try {
    if ($action === 'download_bulk_template') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="tenant_bulk_registration_template.csv"');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['full_name','mobile_number','registration_date','father_name','mother_name','email','gender','date_of_birth','permanent_address','emergency_contact_name','emergency_contact_phone','id_doc_type','id_doc_number','property_name','floor_name','room_number','move_in_date','monthly_rent','security_deposit','advance_payment','settlement_until_date','rent_due_day','electricity_billing_method','initial_meter_reading','notes']);
        $rooms = $pdo->prepare("SELECT p.name property_name,f.floor_name,rm.room_number,rm.monthly_rent FROM tenants_rooms rm JOIN tenants_properties p ON p.id=rm.property_id AND p.subscriber_id=rm.subscriber_id JOIN tenants_floors f ON f.id=rm.floor_id AND f.subscriber_id=rm.subscriber_id WHERE rm.subscriber_id=? AND rm.is_archived=0 AND rm.status='vacant' AND p.is_archived=0 AND f.is_archived=0 AND NOT EXISTS (SELECT 1 FROM tenants_room_allocations al WHERE al.room_id=rm.id AND al.subscriber_id=rm.subscriber_id AND al.is_active=1 AND al.deleted_at IS NULL) ORDER BY p.name,f.sort_order,rm.room_number");
        $rooms->execute([$subscriberId]); $available=$rooms->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if (!$available) fputcsv($out, ['Sample Tenant','9876543210',date('Y-m-d'),'','','','', '', '', '', '', 'Aadhaar','','','','','', '5000','0','0','', '5','unit_based','0','Replace sample data.']);
        foreach ($available as $i=>$room) {
            fputcsv($out, [$i===0?'Sample Tenant':'','',date('Y-m-d'),'','','','','','','','','Aadhaar','',$room['property_name'],$room['floor_name'],$room['room_number'],date('Y-m-d'),$room['monthly_rent'],'0','0','', '5','unit_based','0',$i===0?'Replace this sample row with tenant details.':'']);
        }
        fclose($out); exit;
    }

    if ($action === 'bulk_import_renters' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (empty($_FILES['csv_file']) || ($_FILES['csv_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) tm_json(['ok'=>false,'error'=>'Please select a valid CSV file.'],400);
        $file=$_FILES['csv_file']; if ((int)$file['size']>2*1024*1024) tm_json(['ok'=>false,'error'=>'CSV must be 2 MB or smaller.'],400);
        $fh=fopen($file['tmp_name'],'rb'); if(!$fh) tm_json(['ok'=>false,'error'=>'Unable to read uploaded CSV.'],400);
        $headers=fgetcsv($fh,0,',','"','\\'); if(!$headers || count($headers)<2){fclose($fh);tm_json(['ok'=>false,'error'=>'CSV header row is missing.'],400);}
        $headers=array_map(static fn($h)=>strtolower(trim(preg_replace('/^\xEF\xBB\xBF/','',(string)$h))),$headers); $index=array_flip($headers);
        foreach(['full_name','mobile_number'] as $req) if(!isset($index[$req])){fclose($fh);tm_json(['ok'=>false,'error'=>'Required columns: full_name, mobile_number. Download the updated template.'],400);}
        $allowed=['full_name','mobile_number','registration_date','father_name','mother_name','email','gender','date_of_birth','permanent_address','emergency_contact_name','emergency_contact_phone','id_doc_type','id_doc_number','property_name','floor_name','room_number','move_in_date','monthly_rent','security_deposit','advance_payment','settlement_until_date','rent_due_day','electricity_billing_method','initial_meter_reading','notes'];
        $dateFn=static function($v){$v=trim((string)$v);if($v==='')return null;$formats=['!Y-m-d'=>'Y-m-d','!d/m/Y'=>'d/m/Y','!j/n/Y'=>'j/n/Y','!d-m-Y'=>'d-m-Y','!j-n-Y'=>'j-n-Y','!d.m.Y'=>'d.m.Y','!j.n.Y'=>'j.n.Y','!Y/m/d'=>'Y/m/d'];foreach($formats as $fmt=>$rt){$d=DateTime::createFromFormat($fmt,$v);$e=DateTime::getLastErrors();if($d&&($e===false||(!$e['warning_count']&&!$e['error_count']))&&$d->format($rt)===$v)return $d->format('Y-m-d');}if(preg_match('/^\d{1,5}(?:\.0+)?$/',$v)){ $n=(int)$v;if($n>=1&&$n<=80000)return (new DateTimeImmutable('1899-12-30'))->modify('+'.$n.' days')->format('Y-m-d');}return false;};
        $valid=[];$errors=[];$seenMob=[];$seenRooms=[];$rowNo=1;
        $roomLookup=$pdo->prepare("SELECT rm.id,rm.property_id,rm.floor_id,rm.room_number,rm.monthly_rent FROM tenants_rooms rm JOIN tenants_properties p ON p.id=rm.property_id AND p.subscriber_id=rm.subscriber_id JOIN tenants_floors f ON f.id=rm.floor_id AND f.subscriber_id=rm.subscriber_id WHERE rm.subscriber_id=? AND rm.is_archived=0 AND rm.status='vacant' AND p.is_archived=0 AND f.is_archived=0 AND p.name=? AND f.floor_name=? AND rm.room_number=? LIMIT 1");
        $mobCheck=$pdo->prepare("SELECT id FROM tenants_renters WHERE subscriber_id=? AND mobile_number=? LIMIT 1");
        $roomBusy=$pdo->prepare("SELECT id FROM tenants_room_allocations WHERE subscriber_id=? AND room_id=? AND is_active=1 AND deleted_at IS NULL LIMIT 1");
        while(($data=fgetcsv($fh,0,',','"','\\'))!==false){$rowNo++;if(count($data)===1&&trim((string)$data[0])==='')continue;if($rowNo>501){$errors[]='Import limit is 500 data rows.';break;}$r=[];foreach($allowed as $c)$r[$c]=isset($index[$c])?trim((string)($data[$index[$c]]??'')):'';
            $name=$r['full_name'];$mobile=preg_replace('/\s+/','',$r['mobile_number']);$bad=[];if($name===''||$mobile==='')$bad[]='full_name and mobile_number are required';if($mobile!==''&&!preg_match('/^[0-9+()\-]{7,20}$/',$mobile))$bad[]='invalid mobile number';
            $reg=$r['registration_date']!==''?$dateFn($r['registration_date']):date('Y-m-d');$dob=$r['date_of_birth']!==''?$dateFn($r['date_of_birth']):null;$move=$r['move_in_date']!==''?$dateFn($r['move_in_date']):null;$settle=$r['settlement_until_date']!==''?$dateFn($r['settlement_until_date']):null;
            if($reg===false||$dob===false||$move===false||$settle===false)$bad[]='invalid date; use YYYY-MM-DD or DD/MM/YYYY';
            $rent=$r['monthly_rent']===''?null:(is_numeric($r['monthly_rent'])?(float)$r['monthly_rent']:-1);$deposit=is_numeric($r['security_deposit']===''?'0':$r['security_deposit'])?(float)($r['security_deposit']?:0):-1;$advance=is_numeric($r['advance_payment']===''?'0':$r['advance_payment'])?(float)($r['advance_payment']?:0):-1;
            if(($rent!==null&&$rent<0)||$deposit<0||$advance<0)$bad[]='rent, deposit and advance must be non-negative numbers';
            if($settle&&$move&&$settle<$move)$bad[]='settlement_until_date cannot be before move_in_date';
            $hasAnyRoom=($r['property_name']!==''||$r['floor_name']!==''||$r['room_number']!=='');
            if(!$hasAnyRoom&&($deposit>0||($rent!==null&&$rent>0)||$r['settlement_until_date']!==''))$bad[]='room allocation is required when rent, security deposit or settlement date is supplied';
            $room=null;
            if($hasAnyRoom){if($r['property_name']===''||$r['floor_name']===''||$r['room_number']==='')$bad[]='property_name, floor_name and room_number must all be supplied';else{$roomLookup->execute([$subscriberId,$r['property_name'],$r['floor_name'],$r['room_number']]);$room=$roomLookup->fetch(PDO::FETCH_ASSOC);if(!$room)$bad[]='selected property/floor/room does not exist';else{$roomBusy->execute([$subscriberId,(int)$room['id']]);if($roomBusy->fetchColumn())$bad[]='selected room is already allocated';if(isset($seenRooms[(int)$room['id']]))$bad[]='same room assigned more than once in this file';}}}
            if($mobile!=='' ){if(isset($seenMob[$mobile]))$bad[]='duplicate mobile number in this file';else{$mobCheck->execute([$subscriberId,$mobile]);if($mobCheck->fetchColumn())$bad[]='mobile number already exists';}}
            if($bad){$errors[]='Row '.$rowNo.': '.implode('; ',$bad).'.';continue;}
            $seenMob[$mobile]=true;if($room)$seenRooms[(int)$room['id']]=true;$r['_row']=$rowNo;$r['_mobile']=$mobile;$r['_reg']=$reg;$r['_dob']=$dob?:null;$r['_move']=$move?:$reg;$r['_settle']=$settle?:'';$r['_rent']=$rent;$r['_deposit']=$deposit;$r['_advance']=$advance;$r['_room']=$room;$valid[]=$r;
        }
        fclose($fh);if(count($valid)>500)tm_json(['ok'=>false,'error'=>'Import limit is 500 rows.'],400);
        $needsFinancialPin=false;foreach($valid as $vr){if($vr['_room']||$vr['_deposit']>0||$vr['_advance']>0){$needsFinancialPin=true;break;}}if($needsFinancialPin)tm_require_transaction_pin($pdo,$subscriberId,(string)($_POST['transaction_pin']??''),(string)($_POST['transaction_username']??''));
        $imported=0;
        $pdo->beginTransaction();try{
            foreach($valid as $rowIndex=>$r){
                $savepoint='tm_bulk_row_'.$rowIndex;
                $pdo->exec('SAVEPOINT '.$savepoint);
                try {
                    $code='RNT-'.date('ym').'-'.strtoupper(bin2hex(random_bytes(3)));
                    $pdo->prepare("INSERT INTO tenants_renters (subscriber_id,renter_code,full_name,father_name,mother_name,mobile_number,email,gender,date_of_birth,permanent_address,emergency_contact_name,emergency_contact_phone,id_doc_type,id_doc_number,registration_date,notes,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, 'active')")->execute([$subscriberId,$code,$r['full_name'],$r['father_name'],$r['mother_name'],$r['_mobile'],$r['email'],in_array($r['gender'],['','male','female','other'],true)?$r['gender']:'',$r['_dob'],$r['permanent_address'],$r['emergency_contact_name'],$r['emergency_contact_phone'],$r['id_doc_type']?:'Aadhaar',$r['id_doc_number'],$r['_reg'],$r['notes']]);
                    $renterId=(int)$pdo->lastInsertId();$allocInfo=null;
                    if($r['_room']){$allocInfo=tm_assign_room_to_renter($pdo,$subscriberId,['renter_id'=>$renterId,'room_id'=>(int)$r['_room']['id'],'move_in_date'=>$r['_move'],'settlement_until_date'=>$r['_settle'],'monthly_rent'=>$r['_rent']!==null?$r['_rent']:(float)$r['_room']['monthly_rent'],'security_deposit'=>$r['_deposit'],'rent_due_day'=>max(1,min(28,(int)($r['rent_due_day']?:5))),'electricity_billing_method'=>in_array($r['electricity_billing_method'],['unit_based','fixed','included'],true)?$r['electricity_billing_method']:'unit_based','initial_meter_reading'=>max(0,(float)$r['initial_meter_reading'])]);}
                    if($r['_advance']>0)tm_record_opening_advance_credit($pdo,$subscriberId,$renterId,$allocInfo['allocation_id']??null,(float)$r['_advance'],'Opening advance recorded during bulk registration');
                    tm_financial_audit($pdo,$subscriberId,$renterId,$r['full_name'],'bulk_tenant_registration',0,'completed',[],['allocation_id'=>$allocInfo['allocation_id']??null,'move_in_date'=>$r['_move'],'settlement_until_date'=>$r['_settle'],'monthly_rent'=>$r['_rent'],'security_deposit'=>$r['_deposit'],'advance_payment'=>$r['_advance']]);
                    $pdo->exec('RELEASE SAVEPOINT '.$savepoint);$imported++;
                } catch(Throwable $rowError) {
                    $pdo->exec('ROLLBACK TO SAVEPOINT '.$savepoint);$pdo->exec('RELEASE SAVEPOINT '.$savepoint);
                    $errors[]='Row '.(int)$r['_row'].': import failed: '.$rowError->getMessage();
                }
            }
            $pdo->commit();
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        tm_audit_log($pdo,$subscriberId,'bulk_register_renters','renter','',['imported'=>$imported,'skipped'=>count($errors)]);
        tm_json(['ok'=>true,'imported'=>$imported,'skipped'=>count($errors),'errors'=>array_slice($errors,0,100),'message'=>"Imported {$imported}; skipped ".count($errors).". Room assignments and financial opening balances were applied only for validated rows."]);
    }

    if ($action === 'list_renters') {
        $q = trim((string)($_GET['search'] ?? ''));
        $status = trim((string)($_GET['status'] ?? 'active'));

        $sql = "
            SELECT r.*,
                   al.id AS allocation_id, al.room_id, al.property_id, al.move_in_date,
                   p.name AS property_name, f.floor_name, rm.room_number,
                   ag.monthly_rent AS agreed_rent,
                   (SELECT COALESCE(SUM(rh.remaining_balance),0) FROM tenants_rent_history rh WHERE rh.renter_id = r.id AND rh.subscriber_id = ? AND rh.remaining_balance > 0.009 AND rh.deleted_at IS NULL AND rh.due_date <= CURDATE()) AS total_due
            FROM tenants_renters r
            LEFT JOIN tenants_room_allocations al ON al.renter_id = r.id AND al.is_active = 1 AND al.subscriber_id = ?
            LEFT JOIN tenants_properties p ON p.id = al.property_id
            LEFT JOIN tenants_floors f ON f.id = al.floor_id
            LEFT JOIN tenants_rooms rm ON rm.id = al.room_id
            LEFT JOIN tenants_rent_agreements ag ON ag.allocation_id = al.id AND ag.is_active = 1
            WHERE r.subscriber_id = ?
        ";
        $params = [$subscriberId, $subscriberId, $subscriberId];
        if ($status !== '' && $status !== 'all') {
            $sql .= " AND r.status = ?";
            $params[] = $status;
        }
        if ($q !== '') {
            $sql .= " AND (r.full_name LIKE ? OR r.father_name LIKE ? OR r.mother_name LIKE ? OR r.mobile_number LIKE ? OR r.id_doc_number LIKE ? OR rm.room_number LIKE ?)";
            $like = "%{$q}%";
            array_push($params, $like, $like, $like, $like, $like, $like);
        }
        $sql .= " ORDER BY r.id DESC";
        $st = $pdo->prepare($sql);
        $st->execute($params);

        tm_json(['ok' => true, 'renters' => $st->fetchAll(PDO::FETCH_ASSOC) ?: []]);
    }

    if ($action === 'save_renter' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $id        = (int)($_POST['id'] ?? 0);
        $fullName  = trim((string)($_POST['full_name'] ?? ''));
        $fatherName = trim((string)($_POST['father_name'] ?? ''));
        $motherName = trim((string)($_POST['mother_name'] ?? ''));
        $mobile    = trim((string)($_POST['mobile_number'] ?? ''));
        $email     = trim((string)($_POST['email'] ?? ''));
        $gender    = tm_pick_enum($_POST['gender'] ?? null, ['', 'male', 'female', 'other'], '');
        $dob       = !empty($_POST['date_of_birth']) ? trim((string)$_POST['date_of_birth']) : null;
        $permAddr  = trim((string)($_POST['permanent_address'] ?? ''));
        $emgName   = trim((string)($_POST['emergency_contact_name'] ?? ''));
        $emgPhone  = trim((string)($_POST['emergency_contact_phone'] ?? ''));
        $idType    = trim((string)($_POST['id_doc_type'] ?? 'Aadhaar')) ?: 'Aadhaar';
        $idNumber  = trim((string)($_POST['id_doc_number'] ?? ''));
        $regDate   = !empty($_POST['registration_date']) ? (string)$_POST['registration_date'] : date('Y-m-d');
        $notes     = trim((string)($_POST['notes'] ?? ''));

        if ($fullName === '' || $mobile === '') {
            tm_json(['ok' => false, 'error' => 'Full Name and Mobile Number are required.'], 400);
        }

        $photoPath = null;
        if ($id > 0) {
            $chk = $pdo->prepare("SELECT profile_photo FROM tenants_renters WHERE id = ? AND subscriber_id = ?");
            $chk->execute([$id, $subscriberId]);
            $prevRow = $chk->fetch(PDO::FETCH_ASSOC);
            if (!$prevRow) tm_json(['ok' => false, 'error' => 'Renter not found for your account.'], 404);
            $photoPath = $prevRow['profile_photo'];
        }

        if (!empty($_FILES['profile_photo']) && ($_FILES['profile_photo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $up = tm_handle_upload($_FILES['profile_photo'], $subscriberId, 'photos', tm_image_mimes());
            if (!$up['ok']) tm_json(['ok' => false, 'error' => $up['error']], 400);
            if ($photoPath) tm_delete_uploaded_rel($photoPath);
            $photoPath = $up['rel_path'];
        }

        $pdo->beginTransaction();
        try {
            if ($id > 0) {
                $pdo->prepare("
                    UPDATE tenants_renters SET
                        full_name=?, father_name=?, mother_name=?, profile_photo=?, mobile_number=?, email=?, gender=?, date_of_birth=?,
                        permanent_address=?, emergency_contact_name=?, emergency_contact_phone=?,
                        id_doc_type=?, id_doc_number=?, registration_date=?, notes=?
                    WHERE id = ? AND subscriber_id = ?
                ")->execute([
                    $fullName, $fatherName, $motherName, $photoPath, $mobile, $email, $gender, $dob,
                    $permAddr, $emgName, $emgPhone,
                    $idType, $idNumber, $regDate, $notes,
                    $id, $subscriberId
                ]);
                $renterId = $id;
            } else {
                $code = 'RNT-' . date('ym') . '-' . strtoupper(bin2hex(random_bytes(2)));
                $pdo->prepare("
                    INSERT INTO tenants_renters (
                        subscriber_id, renter_code, full_name, father_name, mother_name, profile_photo, mobile_number, email, gender, date_of_birth,
                        permanent_address, emergency_contact_name, emergency_contact_phone,
                        id_doc_type, id_doc_number, registration_date, notes, status
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')
                ")->execute([
                    $subscriberId, $code, $fullName, $fatherName, $motherName, $photoPath, $mobile, $email, $gender, $dob,
                    $permAddr, $emgName, $emgPhone,
                    $idType, $idNumber, $regDate, $notes
                ]);
                $renterId = (int)$pdo->lastInsertId();
            }

            // Optional supporting documents uploaded with registration/edit
            if (!empty($_FILES['documents']['name'])) {
                $files = $_FILES['documents'];
                $cnt = is_array($files['name']) ? count($files['name']) : 0;
                $insDoc = $pdo->prepare("
                    INSERT INTO tenants_renter_documents (subscriber_id, renter_id, document_type, title, file_path, original_name, mime_type, file_size)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                for ($i = 0; $i < $cnt; $i++) {
                    if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
                    $single = [
                        'name'     => $files['name'][$i],
                        'type'     => $files['type'][$i],
                        'tmp_name' => $files['tmp_name'][$i],
                        'error'    => $files['error'][$i],
                        'size'     => $files['size'][$i],
                    ];
                    $upDoc = tm_handle_upload($single, $subscriberId, 'docs', tm_document_mimes());
                    if ($upDoc['ok']) {
                        $insDoc->execute([
                            $subscriberId, $renterId, $idType, $upDoc['original_name'],
                            $upDoc['rel_path'], $upDoc['original_name'], $upDoc['mime_type'], $upDoc['file_size']
                        ]);
                    }
                }
            }

            // Workflow A: Register and immediately allocate a room if requested
            $allocRoomId = (int)($_POST['allocate_room_id'] ?? 0);
            $initialAdvance = max(0.0, (float)($_POST['initial_advance'] ?? 0));
            $securityDepositInput = max(0.0, (float)($_POST['security_deposit'] ?? 0));
            if ($id === 0 && $allocRoomId <= 0 && $securityDepositInput > 0) throw new InvalidArgumentException('Select a room allocation before recording a security deposit.');
            if ($id === 0 && $allocRoomId <= 0 && trim((string)($_POST['settlement_until_date'] ?? '')) !== '') throw new InvalidArgumentException('Select a room allocation before setting a Settlement Until Date.');
            if ($id === 0 && ($allocRoomId > 0 || $initialAdvance > 0)) tm_require_transaction_pin($pdo,$subscriberId,(string)($_POST['transaction_pin']??''),(string)($_POST['transaction_username']??''));
            $allocInfo = null;
            if ($allocRoomId > 0) {
                $recCharges = json_decode((string)($_POST['recurring_charges_json'] ?? '[]'), true) ?: [];
                $allocInfo = tm_assign_room_to_renter($pdo, $subscriberId, [
                    'renter_id'                  => $renterId,
                    'room_id'                    => $allocRoomId,
                    'move_in_date'               => (trim((string)($_POST['move_in_date'] ?? '')) !== '') ? trim((string)$_POST['move_in_date']) : $regDate,
                    'settlement_until_date'      => $_POST['settlement_until_date'] ?? '',
                    'monthly_rent'               => ($_POST['alloc_monthly_rent'] !== '' && isset($_POST['alloc_monthly_rent'])) ? $_POST['alloc_monthly_rent'] : null,
                    'security_deposit'           => $_POST['security_deposit'] ?? 0,
                    'rent_due_day'               => $_POST['rent_due_day'] ?? 5,
                    'billing_cycle'              => $_POST['billing_cycle'] ?? 'monthly',
                    'electricity_billing_method' => $_POST['electricity_billing_method'] ?? 'unit_based',
                    'initial_meter_reading'      => $_POST['initial_meter_reading'] ?? 0,
                    'recurring_charges'          => $recCharges,
                ]);
            }
            if ($id === 0 && $initialAdvance > 0) tm_record_opening_advance_credit($pdo, $subscriberId, $renterId, $allocInfo['allocation_id'] ?? null, $initialAdvance, 'Opening advance recorded during renter registration');

            $pdo->commit();
            tm_audit_log($pdo,$subscriberId,$id>0?'update_renter':'register_renter','renter',$renterId,['updated_values'=>['full_name'=>$fullName,'mobile_number'=>$mobile,'registration_date'=>$regDate,'allocation_id'=>$allocInfo['allocation_id']??null,'initial_advance'=>$initialAdvance],'amount'=>$initialAdvance]);
            tm_json(['ok' => true, 'renter_id' => $renterId, 'allocation' => $allocInfo]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    if ($action === 'update_settlement_date' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $allocationId=(int)($_POST['allocation_id']??0);$date=trim((string)($_POST['settlement_until_date']??''));
        if($date!==''&&(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||!checkdate((int)substr($date,5,2),(int)substr($date,8,2),(int)substr($date,0,4))))tm_json(['ok'=>false,'error'=>'Enter a valid Settlement Until Date.'],400);
        tm_require_transaction_pin($pdo,$subscriberId,(string)($_POST['transaction_pin']??''),(string)($_POST['transaction_username']??''));
        $pdo->beginTransaction();try{
            $st=$pdo->prepare("SELECT al.*,r.full_name FROM tenants_room_allocations al JOIN tenants_renters r ON r.id=al.renter_id AND r.subscriber_id=al.subscriber_id WHERE al.id=? AND al.subscriber_id=? AND al.is_active=1 FOR UPDATE");$st->execute([$allocationId,$subscriberId]);$al=$st->fetch(PDO::FETCH_ASSOC);if(!$al)throw new RuntimeException('Active allocation not found.');
            if($date!==''&&$date<(string)$al['move_in_date'])throw new RuntimeException('Settlement Until Date cannot be before move-in date.');
            if($date!==''){$endPeriod=(int)date('Y',strtotime($date))*12+(int)date('n',strtotime($date));$q=$pdo->prepare("SELECT COUNT(*) FROM tenants_rent_history WHERE subscriber_id=? AND allocation_id=? AND billing_year*12+billing_month<=? AND deleted_at IS NULL");$q->execute([$subscriberId,$allocationId,$endPeriod]);if((int)$q->fetchColumn()>0)throw new RuntimeException('A rent invoice already exists in the period being marked as paid-through. No existing invoice was changed. Please reconcile those invoices before changing this date.');}
            $pdo->prepare("UPDATE tenants_room_allocations SET settlement_until_date=? WHERE id=? AND subscriber_id=?")->execute([$date!==''?$date:null,$allocationId,$subscriberId]);
            tm_audit_log($pdo,$subscriberId,'update_settlement_until_date','allocation',$allocationId,['renter_id'=>(int)$al['renter_id'],'previous_values'=>['settlement_until_date'=>$al['settlement_until_date']],'updated_values'=>['settlement_until_date'=>$date]]);$pdo->commit();tm_json(['ok'=>true]);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    if ($action === 'moveout_summary') {
        $renterId=(int)($_GET['renter_id']??0);$stR=$pdo->prepare("SELECT id,full_name,advance_balance FROM tenants_renters WHERE id=? AND subscriber_id=?");$stR->execute([$renterId,$subscriberId]);$r=$stR->fetch(PDO::FETCH_ASSOC);if(!$r)tm_json(['ok'=>false,'error'=>'Renter not found.'],404);
        $stD=$pdo->prepare("SELECT COALESCE(SUM(remaining_balance),0) FROM tenants_rent_history WHERE renter_id=? AND subscriber_id=? AND deleted_at IS NULL");$stD->execute([$renterId,$subscriberId]);$dues=round((float)$stD->fetchColumn(),2);
        $stS=$pdo->prepare("SELECT COALESCE(SUM(security_deposit),0) FROM tenants_rent_agreements WHERE renter_id=? AND subscriber_id=?");$stS->execute([$renterId,$subscriberId]);$deposit=round((float)$stS->fetchColumn(),2);$stAdj=$pdo->prepare("SELECT COALESCE(SUM(discount_amount),0) FROM tenants_rent_history WHERE renter_id=? AND subscriber_id=? AND deleted_at IS NULL");$stAdj->execute([$renterId,$subscriberId]);$adjustments=round((float)$stAdj->fetchColumn(),2);$advance=round((float)$r['advance_balance'],2);$stPayTotal=$pdo->prepare("SELECT COALESCE(SUM(amount_received),0) FROM tenants_rent_payments WHERE renter_id=? AND subscriber_id=?");$stPayTotal->execute([$renterId,$subscriberId]);$paymentsReceived=round((float)$stPayTotal->fetchColumn(),2);$credit=$advance+$deposit;
        tm_json(['ok'=>true,'renter'=>['id'=>$renterId,'name'=>$r['full_name']],'outstanding_dues'=>$dues,'payments_received'=>$paymentsReceived,'advance_balance'=>$advance,'security_deposit'=>$deposit,'other_adjustments'=>$adjustments,'final_payable'=>round(max(0,$dues-$credit),2),'potential_refund'=>round(max(0,$credit-$dues),2),'note'=>'Security deposit and advance are shown as credits for reconciliation; they are not automatically deducted from invoice history.']);
    }

    if ($action === 'get_renter_profile') {
        $renterId = (int)($_GET['renter_id'] ?? 0);
        $st = $pdo->prepare("SELECT * FROM tenants_renters WHERE id = ? AND subscriber_id = ?");
        $st->execute([$renterId, $subscriberId]);
        $renter = $st->fetch(PDO::FETCH_ASSOC);
        if (!$renter) tm_json(['ok' => false, 'error' => 'Renter not found.'], 404);

        $stCurr = $pdo->prepare("
            SELECT al.*, p.name AS property_name, f.floor_name, rm.room_number, rm.room_type,
                   ag.id AS agreement_id, ag.monthly_rent, ag.security_deposit, ag.start_date, ag.rent_due_day,
                   ag.billing_cycle, ag.electricity_billing_method, ag.initial_meter_reading, ag.recurring_charges_json
            FROM tenants_room_allocations al
            INNER JOIN tenants_properties p ON p.id = al.property_id
            INNER JOIN tenants_floors f ON f.id = al.floor_id
            INNER JOIN tenants_rooms rm ON rm.id = al.room_id
            LEFT JOIN tenants_rent_agreements ag ON ag.allocation_id = al.id AND ag.is_active = 1
            WHERE al.renter_id = ? AND al.subscriber_id = ? AND al.is_active = 1
            LIMIT 1
        ");
        $stCurr->execute([$renterId, $subscriberId]);
        $currentAlloc = $stCurr->fetch(PDO::FETCH_ASSOC) ?: null;

        $lastReading = null;
        if ($currentAlloc) {
            $stEl = $pdo->prepare("SELECT * FROM tenants_electricity_readings WHERE subscriber_id = ? AND room_id = ? AND is_superseded = 0 ORDER BY reading_date DESC, id DESC LIMIT 1");
            $stEl->execute([$subscriberId, (int)$currentAlloc['room_id']]);
            $lastReading = $stEl->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        $stAllocs = $pdo->prepare("
            SELECT al.*, p.name AS property_name, f.floor_name, rm.room_number, ag.monthly_rent, ag.security_deposit
            FROM tenants_room_allocations al
            INNER JOIN tenants_properties p ON p.id = al.property_id
            INNER JOIN tenants_floors f ON f.id = al.floor_id
            INNER JOIN tenants_rooms rm ON rm.id = al.room_id
            LEFT JOIN tenants_rent_agreements ag ON ag.allocation_id = al.id
            WHERE al.renter_id = ? AND al.subscriber_id = ?
            ORDER BY al.id DESC
        ");
        $stAllocs->execute([$renterId, $subscriberId]);

        $stLed = $pdo->prepare("
            SELECT rh.*, p.name AS property_name, rm.room_number
            FROM tenants_rent_history rh
            LEFT JOIN tenants_properties p ON p.id = rh.property_id
            LEFT JOIN tenants_rooms rm ON rm.id = rh.room_id
            WHERE rh.renter_id = ? AND rh.subscriber_id = ? AND rh.deleted_at IS NULL
            ORDER BY rh.billing_year DESC, rh.billing_month DESC, rh.id DESC
        ");
        $stLed->execute([$renterId, $subscriberId]);
        $ledger = $stLed->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $outstanding = 0.0;
        foreach ($ledger as $row) { if (!empty($row['due_date']) && $row['due_date'] <= date('Y-m-d')) $outstanding += (float)$row['remaining_balance']; }

        $stPay = $pdo->prepare("
            SELECT py.*, rc.receipt_number
            FROM tenants_rent_payments py
            LEFT JOIN tenants_payment_receipts rc ON rc.payment_id = py.id
            WHERE py.renter_id = ? AND py.subscriber_id = ?
            ORDER BY py.payment_date DESC, py.id DESC
        ");
        $stPay->execute([$renterId, $subscriberId]);

        $stDocs = $pdo->prepare("SELECT * FROM tenants_renter_documents WHERE renter_id = ? AND subscriber_id = ? AND is_archived = 0 ORDER BY id DESC");
        $stDocs->execute([$renterId, $subscriberId]);

        // Classify fully settled invoices from their actual payment allocations.
        // Unsettled invoices are kept separate and are never prematurely labelled late.
        $stBehaviour = $pdo->prepare("
            SELECT rh.id, rh.due_date, rh.total_payable,
                   COALESCE(SUM(CASE WHEN pa.allocation_type IN ('invoice','advance_used') THEN pa.allocated_amount ELSE 0 END), 0) AS allocated_total,
                   MAX(py.payment_date) AS final_payment_date
            FROM tenants_rent_history rh
            LEFT JOIN tenants_rent_payment_allocations pa ON pa.rent_history_id = rh.id AND pa.subscriber_id = rh.subscriber_id
            LEFT JOIN tenants_rent_payments py ON py.id = pa.payment_id AND py.subscriber_id = pa.subscriber_id
            WHERE rh.renter_id = ? AND rh.subscriber_id = ? AND rh.deleted_at IS NULL
            GROUP BY rh.id, rh.due_date, rh.total_payable
            ORDER BY rh.due_date ASC
        ");
        $stBehaviour->execute([$renterId, $subscriberId]);
        $behaviour = ['early' => 0, 'on_time' => 0, 'late' => 0, 'unsettled' => 0, 'classified' => 0];
        foreach (($stBehaviour->fetchAll(PDO::FETCH_ASSOC) ?: []) as $item) {
            if ((float)$item['allocated_total'] + 0.009 < (float)$item['total_payable'] || empty($item['final_payment_date'])) { $behaviour['unsettled']++; continue; }
            $behaviour['classified']++;
            $paidDate = substr((string)$item['final_payment_date'], 0, 10);
            if ($paidDate < (string)$item['due_date']) $behaviour['early']++;
            elseif ($paidDate === (string)$item['due_date']) $behaviour['on_time']++;
            else $behaviour['late']++;
        }

        tm_json([
            'ok'                 => true,
            'renter'             => $renter,
            'current_allocation' => $currentAlloc,
            'last_electricity'   => $lastReading,
            'outstanding_amount' => round($outstanding, 2),
            'payment_behavior' => $behaviour,
            'rental_history'     => $stAllocs->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'ledger'             => $ledger,
            'payments'           => $stPay->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'documents'          => $stDocs->fetchAll(PDO::FETCH_ASSOC) ?: [],
        ]);
    }

    if ($action === 'upload_document' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $renterId = (int)($_POST['renter_id'] ?? 0);
        $docType  = trim((string)($_POST['document_type'] ?? 'ID Proof')) ?: 'ID Proof';
        $title    = trim((string)($_POST['title'] ?? 'Supporting Document')) ?: 'Supporting Document';
        $replaceId = (int)($_POST['replace_doc_id'] ?? 0);

        $chk = $pdo->prepare("SELECT id FROM tenants_renters WHERE id = ? AND subscriber_id = ?");
        $chk->execute([$renterId, $subscriberId]);
        if (!$chk->fetchColumn()) tm_json(['ok' => false, 'error' => 'Renter not found.'], 404);

        if (empty($_FILES['file'])) tm_json(['ok' => false, 'error' => 'Select a file to upload.'], 400);
        $up = tm_handle_upload($_FILES['file'], $subscriberId, 'docs', tm_document_mimes());
        if (!$up['ok']) tm_json(['ok' => false, 'error' => $up['error']], 400);

        if ($replaceId > 0) {
            $old = $pdo->prepare("SELECT file_path FROM tenants_renter_documents WHERE id = ? AND renter_id = ? AND subscriber_id = ?");
            $old->execute([$replaceId, $renterId, $subscriberId]);
            $oldPath = $old->fetchColumn();
            if ($oldPath) tm_delete_uploaded_rel((string)$oldPath);
            $pdo->prepare("
                UPDATE tenants_renter_documents SET document_type=?, title=?, file_path=?, original_name=?, mime_type=?, file_size=?, uploaded_at=NOW()
                WHERE id = ? AND subscriber_id = ?
            ")->execute([$docType, $title, $up['rel_path'], $up['original_name'], $up['mime_type'], $up['file_size'], $replaceId, $subscriberId]);
        } else {
            $pdo->prepare("
                INSERT INTO tenants_renter_documents (subscriber_id, renter_id, document_type, title, file_path, original_name, mime_type, file_size)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ")->execute([$subscriberId, $renterId, $docType, $title, $up['rel_path'], $up['original_name'], $up['mime_type'], $up['file_size']]);
        }
        tm_json(['ok' => true]);
    }

    if ($action === 'archive_document' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $docId = (int)($_POST['doc_id'] ?? 0);
        $pdo->prepare("UPDATE tenants_renter_documents SET is_archived = 1 WHERE id = ? AND subscriber_id = ?")->execute([$docId, $subscriberId]);
        tm_json(['ok' => true]);
    }

    if ($action === 'moveout_summary') {
        $renterId=(int)($_GET['renter_id']??0);$stR=$pdo->prepare("SELECT id,full_name,advance_balance FROM tenants_renters WHERE id=? AND subscriber_id=?");$stR->execute([$renterId,$subscriberId]);$r=$stR->fetch(PDO::FETCH_ASSOC);if(!$r)tm_json(['ok'=>false,'error'=>'Renter not found.'],404);
        $stD=$pdo->prepare("SELECT COALESCE(SUM(remaining_balance),0) FROM tenants_rent_history WHERE renter_id=? AND subscriber_id=? AND deleted_at IS NULL");$stD->execute([$renterId,$subscriberId]);$dues=round((float)$stD->fetchColumn(),2);
        $stS=$pdo->prepare("SELECT COALESCE(SUM(security_deposit),0) FROM tenants_rent_agreements WHERE renter_id=? AND subscriber_id=?");$stS->execute([$renterId,$subscriberId]);$deposit=round((float)$stS->fetchColumn(),2);$stAdj=$pdo->prepare("SELECT COALESCE(SUM(discount_amount),0) FROM tenants_rent_history WHERE renter_id=? AND subscriber_id=? AND deleted_at IS NULL");$stAdj->execute([$renterId,$subscriberId]);$adjustments=round((float)$stAdj->fetchColumn(),2);$advance=round((float)$r['advance_balance'],2);$stPayTotal=$pdo->prepare("SELECT COALESCE(SUM(amount_received),0) FROM tenants_rent_payments WHERE renter_id=? AND subscriber_id=?");$stPayTotal->execute([$renterId,$subscriberId]);$paymentsReceived=round((float)$stPayTotal->fetchColumn(),2);$credit=$advance+$deposit;
        tm_json(['ok'=>true,'renter'=>['id'=>$renterId,'name'=>$r['full_name']],'outstanding_dues'=>$dues,'payments_received'=>$paymentsReceived,'advance_balance'=>$advance,'security_deposit'=>$deposit,'other_adjustments'=>$adjustments,'final_payable'=>round(max(0,$dues-$credit),2),'potential_refund'=>round(max(0,$credit-$dues),2),'note'=>'Security deposit and advance are shown as credits for reconciliation; they are not automatically deducted from invoice history.']);
    }

    if ($action === 'mark_moved_out' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $renterId=(int)($_POST['renter_id']??0);$moveOutDate=trim((string)($_POST['move_out_date']??date('Y-m-d')));$targetStatus=(($_POST['target_status']??'moved_out')==='archived')?'archived':'moved_out';
        if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$moveOutDate)||!checkdate((int)substr($moveOutDate,5,2),(int)substr($moveOutDate,8,2),(int)substr($moveOutDate,0,4)))tm_json(['ok'=>false,'error'=>'Invalid move-out date.'],400);
        tm_require_transaction_pin($pdo,$subscriberId,(string)($_POST['transaction_pin']??''),(string)($_POST['transaction_username']??''));
        $pdo->beginTransaction();try{
            $stR=$pdo->prepare("SELECT full_name,advance_balance FROM tenants_renters WHERE id=? AND subscriber_id=? FOR UPDATE");$stR->execute([$renterId,$subscriberId]);$r=$stR->fetch(PDO::FETCH_ASSOC);if(!$r)throw new RuntimeException('Renter not found.');
            $stDue=$pdo->prepare("SELECT COALESCE(SUM(remaining_balance),0) FROM tenants_rent_history WHERE renter_id=? AND subscriber_id=? AND deleted_at IS NULL");$stDue->execute([$renterId,$subscriberId]);$dues=round((float)$stDue->fetchColumn(),2);
            $stDep=$pdo->prepare("SELECT COALESCE(SUM(security_deposit),0) FROM tenants_rent_agreements WHERE renter_id=? AND subscriber_id=?");$stDep->execute([$renterId,$subscriberId]);$deposit=round((float)$stDep->fetchColumn(),2);$advance=round((float)$r['advance_balance'],2);
            $stAl=$pdo->prepare("SELECT id,room_id FROM tenants_room_allocations WHERE renter_id=? AND subscriber_id=? AND is_active=1 FOR UPDATE");$stAl->execute([$renterId,$subscriberId]);
            foreach($stAl->fetchAll(PDO::FETCH_ASSOC) as $a){$pdo->prepare("UPDATE tenants_room_allocations SET is_active=0,active_room_lock=NULL,move_out_date=?,close_reason=? WHERE id=? AND subscriber_id=?")->execute([$moveOutDate,'Renter '.$targetStatus,(int)$a['id'],$subscriberId]);$pdo->prepare("UPDATE tenants_rent_agreements SET is_active=0,end_date=? WHERE allocation_id=? AND subscriber_id=?")->execute([$moveOutDate,(int)$a['id'],$subscriberId]);$pdo->prepare("UPDATE tenants_rooms SET status='vacant' WHERE id=? AND subscriber_id=?")->execute([(int)$a['room_id'],$subscriberId]);}
            $pdo->prepare("UPDATE tenants_renters SET status=? WHERE id=? AND subscriber_id=?")->execute([$targetStatus,$renterId,$subscriberId]);
            $pdo->prepare("DELETE FROM tenants_renter_users WHERE renter_id=? AND subscriber_id=?")->execute([$renterId,$subscriberId]);
            tm_audit_log($pdo,$subscriberId,'renter_'.$targetStatus,'renter',$renterId,['date'=>$moveOutDate,'amount'=>0,'previous_values'=>['status'=>'active'],'updated_values'=>['status'=>$targetStatus,'move_out_date'=>$moveOutDate,'outstanding_dues'=>$dues,'advance_balance'=>$advance,'security_deposit'=>$deposit,'final_payable'=>max(0,$dues-$advance-$deposit),'potential_refund'=>max(0,$advance+$deposit-$dues)],'notes'=>'Move-out preserves all invoices, payments and receipts. Credits require separate reconciliation.']);$pdo->commit();
            tm_json(['ok'=>true,'financial_summary'=>['outstanding_dues'=>$dues,'advance_balance'=>$advance,'security_deposit'=>$deposit,'final_payable'=>max(0,$dues-$advance-$deposit),'potential_refund'=>max(0,$advance+$deposit-$dues)]]);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    if ($action === 'unassigned_renters') {
        $q = trim((string)($_GET['search'] ?? ''));
        $sql = "
            SELECT r.id, r.full_name, r.mobile_number, r.email, r.renter_code, r.status, r.registration_date
            FROM tenants_renters r
            WHERE r.subscriber_id = ?
              AND r.status = 'active'
              AND NOT EXISTS (
                SELECT 1 FROM tenants_room_allocations al
                WHERE al.renter_id = r.id AND al.subscriber_id = r.subscriber_id AND al.is_active = 1
              )
        ";
        $params = [$subscriberId];
        if ($q !== '') {
            $sql .= " AND (r.full_name LIKE ? OR r.mobile_number LIKE ? OR r.email LIKE ? OR r.renter_code LIKE ?)";
            $like = "%{$q}%";
            $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like;
        }
        $sql .= " ORDER BY r.full_name ASC, r.id DESC LIMIT 25";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        tm_json(['ok' => true, 'renters' => $st->fetchAll(PDO::FETCH_ASSOC) ?: []]);
    }

    if ($action === 'allocate_room' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $renterId = (int)($_POST['renter_id'] ?? 0);
        $roomId   = (int)($_POST['room_id'] ?? 0);
        if ($renterId <= 0 || $roomId <= 0) tm_json(['ok' => false, 'error' => 'Renter and Room are required.'], 400);
        $stChk = $pdo->prepare("SELECT rm.*, COALESCE(al.id,0) AS active_allocation_id FROM tenants_rooms rm LEFT JOIN tenants_room_allocations al ON al.room_id = rm.id AND al.is_active = 1 AND al.subscriber_id = ? WHERE rm.id = ? AND rm.subscriber_id = ? AND rm.is_archived = 0");
        $stChk->execute([$subscriberId, $roomId, $subscriberId]);
        $room = $stChk->fetch(PDO::FETCH_ASSOC);
        if (!$room) tm_json(['ok' => false, 'error' => 'Selected room does not exist.'], 404);
        if ((int)$room['active_allocation_id'] > 0) tm_json(['ok' => false, 'error' => 'This room is already allotted to a renter.'], 409);
        if ((string)$room['status'] !== 'vacant') tm_json(['ok' => false, 'error' => 'This room is not vacant (status: ' . str_replace('_', ' ', (string)$room['status']) . ').'], 409);
        tm_require_transaction_pin($pdo, $subscriberId, (string)($_POST['transaction_pin'] ?? ''), (string)($_POST['transaction_username'] ?? ''));
        $allocInfo = tm_assign_room_to_renter($pdo, $subscriberId, [
            'renter_id'    => $renterId,
            'room_id'      => $roomId,
            'move_in_date' => (trim((string)($_POST['move_in_date'] ?? '')) !== '') ? trim((string)$_POST['move_in_date']) : date('Y-m-d'),
            'monthly_rent' => ($_POST['monthly_rent'] ?? '') !== '' ? $_POST['monthly_rent'] : null,
            'security_deposit' => (float)($_POST['security_deposit'] ?? 0),
            'rent_due_day' => $_POST['rent_due_day'] ?? 5,
            'billing_cycle' => $_POST['billing_cycle'] ?? 'monthly',
            'electricity_billing_method' => $_POST['electricity_billing_method'] ?? 'unit_based',
            'settlement_until_date' => $_POST['settlement_until_date'] ?? '',
        ]);
        tm_json(['ok' => true, 'allocation' => $allocInfo]);
    }

    if ($action === 'get_renter_user') {
        $renterId = (int)($_GET['renter_id'] ?? 0);
        if ($renterId <= 0) tm_json(['ok' => false, 'error' => 'Renter is required.'], 400);
        $st = $pdo->prepare("SELECT id, renter_id, username, display_name, is_enabled, created_at FROM tenants_renter_users WHERE renter_id = ? AND subscriber_id = ? LIMIT 1");
        $st->execute([$renterId, $subscriberId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        tm_json(['ok' => true, 'user' => $row ?: null]);
    }

    if ($action === 'save_renter_user' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $renterId = (int)($_POST['renter_id'] ?? 0);
        $username = strtolower(trim((string)($_POST['username'] ?? '')));
        $display  = trim((string)($_POST['display_name'] ?? ''));
        $pin      = (string)($_POST['pin'] ?? '');
        $enabled  = ($_POST['is_enabled'] ?? '1') === '0' ? 0 : 1;
        if ($renterId <= 0) tm_json(['ok' => false, 'error' => 'Renter is required.'], 400);
        if (!preg_match('/^[a-z0-9_.-]{3,80}$/', $username)) tm_json(['ok' => false, 'error' => 'Username must be 3-80 characters: lowercase letters, numbers, dots, dashes or underscores.'], 400);
        $chk = $pdo->prepare("SELECT full_name FROM tenants_renters WHERE id = ? AND subscriber_id = ?");
        $chk->execute([$renterId, $subscriberId]);
        $renter = $chk->fetch(PDO::FETCH_ASSOC);
        if (!$renter) tm_json(['ok' => false, 'error' => 'Renter not found.'], 404);
        if ($display === '') $display = (string)$renter['full_name'];

        $st = $pdo->prepare("SELECT id FROM tenants_renter_users WHERE renter_id = ? AND subscriber_id = ? LIMIT 1");
        $st->execute([$renterId, $subscriberId]);
        $existingId = (int)($st->fetchColumn() ?: 0);

        $dup = $pdo->prepare("SELECT id FROM tenants_renter_users WHERE subscriber_id = ? AND username = ? AND renter_id <> ? LIMIT 1");
        $dup->execute([$subscriberId, $username, $renterId]);
        if ($dup->fetchColumn()) tm_json(['ok' => false, 'error' => 'That username is already taken. Please choose another.'], 409);

        if ($existingId > 0) {
            if ($pin !== '' && !preg_match('/^\d{4}$/', $pin)) tm_json(['ok' => false, 'error' => 'PIN must be exactly 4 digits.'], 400);
            if ($pin !== '') {
                $pdo->prepare("UPDATE tenants_renter_users SET username = ?, display_name = ?, pin_hash = ?, is_enabled = ? WHERE id = ? AND subscriber_id = ?")
                    ->execute([$username, $display, password_hash($pin, PASSWORD_DEFAULT), $enabled, $existingId, $subscriberId]);
            } else {
                $pdo->prepare("UPDATE tenants_renter_users SET username = ?, display_name = ?, is_enabled = ? WHERE id = ? AND subscriber_id = ?")
                    ->execute([$username, $display, $enabled, $existingId, $subscriberId]);
            }
        } else {
            if (!preg_match('/^\d{4}$/', $pin)) tm_json(['ok' => false, 'error' => 'PIN must be exactly 4 digits.'], 400);
            $pdo->prepare("INSERT INTO tenants_renter_users (subscriber_id, renter_id, username, display_name, pin_hash, is_enabled, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)")
                ->execute([$subscriberId, $renterId, $username, $display, password_hash($pin, PASSWORD_DEFAULT), $enabled, tm_current_user_id()]);
        }
        tm_audit_log($pdo, $subscriberId, $existingId > 0 ? 'update_renter_user' : 'create_renter_user', 'renter', $renterId, ['username' => $username, 'enabled' => $enabled]);
        tm_json(['ok' => true, 'username' => $username, 'display_name' => $display, 'is_enabled' => $enabled, 'renter_id' => $renterId]);
    }

    if ($action === 'delete_renter_user' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $renterId = (int)($_POST['renter_id'] ?? 0);
        if ($renterId <= 0) tm_json(['ok' => false, 'error' => 'Renter is required.'], 400);
        $st = $pdo->prepare("SELECT username FROM tenants_renter_users WHERE renter_id = ? AND subscriber_id = ? LIMIT 1");
        $st->execute([$renterId, $subscriberId]);
        $uname = (string)($st->fetchColumn() ?: '');
        $pdo->prepare("DELETE FROM tenants_renter_users WHERE renter_id = ? AND subscriber_id = ?")->execute([$renterId, $subscriberId]);
        if ($uname !== '') tm_audit_log($pdo, $subscriberId, 'delete_renter_user', 'renter', $renterId, ['username' => $uname]);
        tm_json(['ok' => true]);
    }

    tm_json(['ok' => false, 'error' => 'Unsupported renter action.'], 400);
} catch (Throwable $e) {
    tm_json(['ok' => false, 'error' => $e->getMessage()], 400);
}
