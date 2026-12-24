<?php

namespace urgesta\polls\services;

/**
 * Turns a poll's counts into CSV text. Counts only: the plugin keeps nothing else.
 */
class CsvExport
{
    /**
     * @param string $question the poll question
     * @param array<int,array{label:string,votes:int}> $answers
     * @param int $voters how many browsers voted
     */
    public static function build(string $question, array $answers, int $voters): string
    {
        $total = array_sum(array_column($answers, 'votes'));
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, ['Question', self::safe($question)], ',', '"', '');
        fputcsv($handle, ['Answer', 'Votes', 'Percent of votes'], ',', '"', '');
        foreach ($answers as $a) {
            fputcsv($handle, [
                self::safe((string)$a['label']),
                (int)$a['votes'],
                PollRules::percent((int)$a['votes'], (int)$total),
            ], ',', '"', '');
        }
        fputcsv($handle, ['Total votes', (int)$total, ''], ',', '"', '');
        fputcsv($handle, ['Voters', $voters, ''], ',', '"', '');
        rewind($handle);
        $csv = (string)stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /** A cell that starts with = + - @ tab or CR is read as a formula by spreadsheets: put an apostrophe in front. */
    public static function safe(string $value): string
    {
        if ($value !== '' && strpos("=+-@\t\r", $value[0]) !== false) {
            return "'" . $value;
        }

        return $value;
    }

    /** A file name safe in a header: letters, digits and dashes only. */
    public static function fileName(string $question, int $pollId): string
    {
        $slug = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($question)), '-');
        $slug = substr($slug, 0, 40);

        return 'poll-' . $pollId . ($slug !== '' ? '-' . $slug : '') . '.csv';
    }
}
