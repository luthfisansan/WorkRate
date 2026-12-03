<?php

namespace App\Domain\Reporting\Support;

class ExcelFormulaSanitizer
{
    /**
     * Awalan sel berbahaya yang dapat memicu formula injection di Excel/LibreOffice/Google Sheets.
     *
     * @var list<string>
     */
    private const DANGEROUS_PREFIXES = ['=', '+', '-', '@'];

    /**
     * Cegah CSV/Excel formula injection dengan menambahkan tanda kutip tunggal di awal nilai teks berbahaya.
     */
    public static function sanitize(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        if ($value === '') {
            return '';
        }

        $firstChar = $value[0];
        $trimmedFirstChar = ltrim($value, " \t\r\n\0\x0B")[0] ?? '';

        if (
            in_array($firstChar, self::DANGEROUS_PREFIXES, true)
            || in_array($trimmedFirstChar, self::DANGEROUS_PREFIXES, true)
            || in_array($firstChar, ["\t", "\r", "\n"], true)
        ) {
            return "'".$value;
        }

        return $value;
    }

    /**
     * @param  array<int|string, mixed>  $row
     * @return array<int|string, mixed>
     */
    public static function sanitizeRow(array $row): array
    {
        return array_map(
            static fn (mixed $cell): mixed => self::sanitize($cell),
            $row,
        );
    }
}
