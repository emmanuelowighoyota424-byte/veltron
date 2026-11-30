<?php
declare(strict_types=1);
namespace Veltron\Support;

final class Env
{
    public static function load(string $file): void
    {
        if (!is_file($file) || !is_readable($file)) return;
        $values = parse_ini_file($file, false, INI_SCANNER_RAW);
        if (!is_array($values)) throw new \RuntimeException('Unable to parse environment configuration.');
        foreach ($values as $key => $value) {
            if (!is_string($key) || getenv($key) !== false) continue;
            if (is_string($value)) {
                $value = trim($value);
                if (strlen($value) >= 2 && (($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === "'" && str_ends_with($value, "'")))) {
                    $value = substr($value, 1, -1);
                }
            }
            putenv($key . '=' . (string)$value);
            $_ENV[$key] = (string)$value;
        }
    }
}
