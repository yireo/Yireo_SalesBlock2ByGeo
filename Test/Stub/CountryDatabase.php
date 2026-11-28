<?php declare(strict_types=1);

namespace Yireo\SalesBlock2ByGeo\Test\Stub;

use InvalidArgumentException;

/**
 * Minimal MaxMind country database: 0.0.0.0/1 is located in the given country, 128.0.0.0/1 is unknown
 */
class CountryDatabase
{
    public const KNOWN_IP = '81.2.69.160';
    public const UNKNOWN_IP = '200.1.1.1';

    public static function create(string $countryCode = 'nl', string $continentCode = 'eu'): string
    {
        $nodeCount = 1;
        $dataPointer = $nodeCount + 16;
        $searchTree = substr(pack('N', $dataPointer), 1) . substr(pack('N', $nodeCount), 1);

        $data = self::encode([
            'continent' => ['code' => $continentCode],
            'country' => ['iso_code' => $countryCode],
        ]);

        $metadata = self::encode([
            'binary_format_major_version' => 2,
            'binary_format_minor_version' => 0,
            'build_epoch' => 1700000000,
            'database_type' => 'GeoLite2-Country',
            'description' => ['en' => 'Test database'],
            'ip_version' => 4,
            'languages' => ['en'],
            'node_count' => $nodeCount,
            'record_size' => 24,
        ]);

        return $searchTree . str_repeat("\0", 16) . $data . "\xAB\xCD\xEFMaxMind.com" . $metadata;
    }

    private static function encode(mixed $value): string
    {
        if (is_string($value)) {
            return self::control(2, strlen($value)) . $value;
        }

        if (is_int($value)) {
            $bytes = ltrim(pack('N', $value), "\0");
            return self::control(6, strlen($bytes)) . $bytes;
        }

        $value = (array)$value;
        if (array_is_list($value)) {
            return self::control(0, count($value)) . chr(4) . implode('', array_map([self::class, 'encode'], $value));
        }

        $encoded = self::control(7, count($value));
        foreach ($value as $key => $item) {
            $encoded .= self::encode((string)$key) . self::encode($item);
        }

        return $encoded;
    }

    private static function control(int $type, int $size): string
    {
        if ($size < 0 || $size > 28) {
            throw new InvalidArgumentException('Values larger than 28 bytes or items are not supported');
        }

        return pack('C', ($type << 5) | $size);
    }
}
