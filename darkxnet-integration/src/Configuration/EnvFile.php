<?php

declare(strict_types=1);

namespace Darkxnet\Configuration;

use RuntimeException;

final class EnvFile
{
    /**
     * @return array<string, string>
     */
    public static function read(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException("Environment file is missing or unreadable: {$path}");
        }

        $values = [];
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            throw new RuntimeException("Unable to read environment file: {$path}");
        }

        foreach ($lines as $index => $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }

            if (!preg_match('/^\s*(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)\s*$/', $line, $matches)) {
                throw new RuntimeException('Invalid environment assignment on line '.($index + 1));
            }

            $key = $matches[1];
            if (array_key_exists($key, $values)) {
                throw new RuntimeException("Duplicate environment variable {$key}");
            }
            $values[$key] = self::parseValue($matches[2], $index + 1);
        }

        return $values;
    }

    /**
     * @param array<string, string> $values
     */
    public static function serialize(array $values, string $header): string
    {
        $lines = ['# '.$header];
        foreach ($values as $key => $value) {
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
                throw new RuntimeException("Invalid environment variable name: {$key}");
            }
            if (str_contains($value, "\n") || str_contains($value, "\r")) {
                throw new RuntimeException("Multiline environment value is not supported: {$key}");
            }

            $escaped = str_replace(
                ['\\', '"', '$'],
                ['\\\\', '\\"', '\\$'],
                $value
            );
            $lines[] = $key.'="'.$escaped.'"';
        }

        return implode(PHP_EOL, $lines).PHP_EOL;
    }

    private static function parseValue(string $raw, int $line): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }

        $quote = $raw[0];
        if ($quote === '"' || $quote === "'") {
            $closing = strrpos($raw, $quote);
            if ($closing === 0 || $closing === false) {
                throw new RuntimeException("Unclosed quoted value on line {$line}");
            }
            $trailing = trim(substr($raw, $closing + 1));
            if ($trailing !== '' && !str_starts_with($trailing, '#')) {
                throw new RuntimeException("Unexpected content after quoted value on line {$line}");
            }

            $value = substr($raw, 1, $closing - 1);
            if ($quote === '"') {
                return preg_replace_callback(
                    '/\\\\(["\\\\$nr])/',
                    static fn (array $match): string => match ($match[1]) {
                        'n' => "\n",
                        'r' => "\r",
                        default => $match[1],
                    },
                    $value
                ) ?? $value;
            }

            return $value;
        }

        $comment = strpos($raw, ' #');
        if ($comment !== false) {
            $raw = substr($raw, 0, $comment);
        }

        return trim($raw);
    }
}
