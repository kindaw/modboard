<?php

namespace Kindaw\Modboard\Support;

/**
 * A zip written straight to the output, one entry at a time, so a big download starts at once and nothing is built
 * on disk. Entries are stored, not compressed (jars are zips already). No zip64: under 4 GB and 65535 entries.
 */
final class ZipStream
{
    private string $directory = '';

    private int $offset = 0;

    private int $count = 0;

    public function addFile(string $name, string $path): void
    {
        $this->header($name, (int) hexdec((string) hash_file('crc32b', $path)), (int) filesize($path));
        $in = fopen($path, 'rb'); // streamed: a jar can be large
        while ($in !== false && ! feof($in)) {
            $this->send((string) fread($in, 1 << 18));
        }
        if ($in !== false) {
            fclose($in);
        }
    }

    public function addString(string $name, string $body): void
    {
        $this->header($name, crc32($body), strlen($body));
        $this->send($body);
    }

    public function finish(): void
    {
        $start = $this->offset;
        $this->send($this->directory);
        $this->send("PK\x05\x06".pack('vvvvVVv', 0, 0, $this->count, $this->count, strlen($this->directory), $start, 0));
    }

    private function header(string $name, int $crc, int $size): void
    {
        // version, UTF-8 name flag, stored, time, date (1 Jan 1980), crc, sizes, name length, extra length
        $common = pack('vvvvvVVVvv', 20, 0x0800, 0, 0, 0x21, $crc, $size, $size, strlen($name), 0);
        $this->directory .= "PK\x01\x02".pack('v', 20).$common.pack('vvvVV', 0, 0, 0, 0, $this->offset).$name;
        $this->count++;
        $this->send("PK\x03\x04".$common.$name);
    }

    private function send(string $bytes): void
    {
        $this->offset += strlen($bytes);
        echo $bytes;
        if (ob_get_level() > 0) {
            ob_flush();
        }
        flush();
    }
}
