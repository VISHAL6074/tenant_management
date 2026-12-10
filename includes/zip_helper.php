<?php
/**
 * admin/tenant_management/includes/zip_helper.php
 * Portable ZIP Archive Builder.
 * Uses ZipArchive when enabled, falling back cleanly to pure-PHP PKZIP (gzdeflate + crc32)
 * when php_zip extension is absent (as observed in standard XAMPP installs).
 */

if (!defined('TM_ZIP_HELPER_LOADED')) {
    define('TM_ZIP_HELPER_LOADED', true);

    class TmZipBuilder
    {
        private array $entries = [];

        public function addFromString(string $localName, string $content): void
        {
            $localName = ltrim(str_replace('\\', '/', $localName), '/');
            $this->entries[] = [
                'name'    => $localName,
                'content' => $content,
                'mtime'   => time(),
            ];
        }

        public function addFile(string $filePath, string $localName): bool
        {
            if (!is_file($filePath) || !is_readable($filePath)) {
                return false;
            }
            $data = @file_get_contents($filePath);
            if ($data === false) {
                return false;
            }
            $this->addFromString($localName, $data);
            return true;
        }

        public function saveTo(string $destPath): bool
        {
            $dir = dirname($destPath);
            if (!is_dir($dir) && !@mkdir($dir, 0750, true)) {
                return false;
            }

            if (class_exists('ZipArchive')) {
                $zip = new ZipArchive();
                if ($zip->open($destPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
                    foreach ($this->entries as $entry) {
                        $zip->addFromString($entry['name'], $entry['content']);
                    }
                    $ok = $zip->close();
                    return $ok && is_file($destPath) && filesize($destPath) > 0;
                }
            }

            // Pure-PHP PKZIP builder (no ZipArchive extension required)
            $binary = $this->buildPureZipBinary();
            $bytes = @file_put_contents($destPath, $binary);
            return $bytes !== false && $bytes >= 22 && is_file($destPath) && filesize($destPath) > 0;
        }

        public function entryCount(): int
        {
            return count($this->entries);
        }

        private function buildPureZipBinary(): string
        {
            $datasec = [];
            $ctrlDir = [];
            $oldOffset = 0;

            foreach ($this->entries as $entry) {
                $name = $entry['name'];
                $data = $entry['content'];
                $dosTime = $this->unixToDosTime($entry['mtime']);

                $uncompressedLen = strlen($data);
                $crc = crc32($data);
                // Unsigned 32-bit CRC for pack('V')
                if (function_exists('gzdeflate')) {
                    $compressed = gzdeflate($data, 6);
                    $method = 8; // Deflate
                } else {
                    $compressed = $data;
                    $method = 0; // Store
                }
                $compressedLen = strlen($compressed);

                // Local File Header
                $localHeader = "\x50\x4b\x03\x04"
                    . pack('v', 20)                  // version needed
                    . pack('v', 0x0800)              // UTF-8 filename flag
                    . pack('v', $method)             // compression method
                    . pack('V', $dosTime)            // mod time/date
                    . pack('V', $crc)                // crc32
                    . pack('V', $compressedLen)      // compressed size
                    . pack('V', $uncompressedLen)    // uncompressed size
                    . pack('v', strlen($name))       // filename len
                    . pack('v', 0);                  // extra field len

                $fr = $localHeader . $name . $compressed;
                $datasec[] = $fr;

                // Central Directory Header
                $cd = "\x50\x4b\x01\x02"
                    . pack('v', 0x0314)              // version made by
                    . pack('v', 20)                  // version needed
                    . pack('v', 0x0800)              // UTF-8 flag
                    . pack('v', $method)             // method
                    . pack('V', $dosTime)            // mod time/date
                    . pack('V', $crc)                // crc32
                    . pack('V', $compressedLen)
                    . pack('V', $uncompressedLen)
                    . pack('v', strlen($name))
                    . pack('v', 0)                   // extra len
                    . pack('v', 0)                   // comment len
                    . pack('v', 0)                   // disk start
                    . pack('v', 0)                   // internal attrs
                    . pack('V', 32)                  // external attrs
                    . pack('V', $oldOffset);         // relative offset

                $ctrlDir[] = $cd . $name;
                $oldOffset += strlen($fr);
            }

            $dataBlock = implode('', $datasec);
            $cdBlock   = implode('', $ctrlDir);
            $count     = count($ctrlDir);

            // End of Central Directory Record
            $eocd = "\x50\x4b\x05\x06"
                . pack('v', 0)
                . pack('v', 0)
                . pack('v', $count)
                . pack('v', $count)
                . pack('V', strlen($cdBlock))
                . pack('V', strlen($dataBlock))
                . pack('v', 0);

            return $dataBlock . $cdBlock . $eocd;
        }

        private function unixToDosTime(int $unixTime): int
        {
            $dt = getdate($unixTime);
            if ($dt['year'] < 1980) {
                $dt['year'] = 1980; $dt['mon'] = 1; $dt['mday'] = 1;
                $dt['hours'] = 0; $dt['minutes'] = 0; $dt['seconds'] = 0;
            }
            return (($dt['year'] - 1980) << 25)
                | ($dt['mon'] << 21)
                | ($dt['mday'] << 16)
                | ($dt['hours'] << 11)
                | ($dt['minutes'] << 5)
                | ($dt['seconds'] >> 1);
        }
    }
}
