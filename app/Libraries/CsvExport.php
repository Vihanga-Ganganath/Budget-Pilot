<?php

final class CsvExport
{
    // Preserve the two export formats' original formula-prefix rules.
    public const MODERATION_PREFIX = '/^[\s]*[=+@-]/u';
    public const SECURITY_PREFIX = '/^[=+@\-\t\r]/';

    /** @return resource */
    public static function open(string $filename, ?string $cacheControl = null, bool $bom = false)
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        if ($cacheControl !== null) {
            header('Cache-Control: ' . $cacheControl);
        }
        $out = fopen('php://output', 'w');
        if ($bom) {
            fwrite($out, "\xEF\xBB\xBF");
        }
        return $out;
    }

    public static function escapeCells(array $cells, string $prefixPattern): array
    {
        foreach ($cells as $key => $value) {
            $value = (string)$value;
            $cells[$key] = preg_match($prefixPattern, $value) ? "'" . $value : $value;
        }
        return $cells;
    }
}
