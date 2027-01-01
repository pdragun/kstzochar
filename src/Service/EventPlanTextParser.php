<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\SportType;
use App\Model\EventPlanRow;
use App\Repository\SportTypeRepository;
use DateTimeImmutable;

/**
 * Reads a year's plan written as text, one event per line: date, title, transport types. The line is CSV, cells copied
 * from a spreadsheet (tabs) or plain text, such as "3.-7.2.,Oravice,"P,L"" or "4. 2. – 8. 2. Oravice P, L".
 */
final readonly class EventPlanTextParser
{
    /** "3.-7.2.", "27.8.-5.9.", "4. 2. – 8. 2." or "6.1.", also without the last dot and with a year */
    private const string DATE = '(?:(?<d1>\d{1,2})(?:\.\s*(?<m1>\d{1,2}))?\.?(?:\s*(?<y1>\d{4}))?\s*[-–—]\s*(?<d2>\d{1,2})\.\s*(?<m2>\d{1,2})\.?(?:\s*(?<y2>\d{4}))?'
        . '|(?<d>\d{1,2})\.\s*(?<m>\d{1,2})\.?(?:\s*(?<y>\d{4}))?)(?!\d)';

    public function __construct(private SportTypeRepository $sportTypeRepository)
    {
    }

    /** @return array{rows: list<EventPlanRow>, rest: string} The events, and the lines that aren't one, to show again */
    public function parse(string $text, int $year): array
    {
        $sportTypes = [];
        foreach ($this->sportTypeRepository->findAll() as $sportType) {
            $sportTypes[mb_strtolower($sportType->getShortcut())] = $sportType;
        }

        $rows = [];
        $rest = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $fields = $this->split($line, $sportTypes);
            $row = $fields === null ? null : $this->row($fields, $year, $sportTypes);
            if ($row !== null) {
                $rows[] = $row;
            } elseif (trim($line, " \t,;\u{a0}") !== '') {
                $rest[] = $line;
            }
        }

        return ['rows' => $rows, 'rest' => implode("\n", $rest)];
    }

    /**
     * @param array<string, SportType> $sportTypes
     * @return array{string, string, string}|null Date, title and transport types
     */
    private function split(string $line, array $sportTypes): ?array
    {
        $line = str_replace("\u{a0}", ' ', $line);
        foreach (["\t", ';', ','] as $separator) {
            $cells = array_map(static fn (?string $cell): string => trim((string) $cell), str_getcsv($line, $separator, '"', ''));
            if (count($cells) > 1 && preg_match('/^' . self::DATE . '$/u', $cells[0]) === 1) {
                return [$cells[0], $cells[1], implode(',', array_slice($cells, 2))];
            }
        }

        if (preg_match('/^\s*(?<date>' . self::DATE . ')\s*(?<text>.+)$/u', $line, $match) !== 1) {
            return null;
        }
        // in plain text only the exact shortcuts count, so that a title's last word isn't taken for one
        $shortcuts = implode('|', array_map(
            static fn (SportType $sportType): string => preg_quote($sportType->getShortcut(), '/'),
            array_values($sportTypes),
        ));
        if ($shortcuts !== '' && preg_match('/^(.+?)[\s,]+((?:' . $shortcuts . ')(?:\s*,\s*(?:' . $shortcuts . '))*)\s*$/u', $match['text'], $parts) === 1) {
            return [$match['date'], $parts[1], $parts[2]];
        }

        return [$match['date'], $match['text'], ''];
    }

    /**
     * @param array{string, string, string} $fields
     * @param array<string, SportType> $sportTypes
     */
    private function row(array $fields, int $year, array $sportTypes): ?EventPlanRow
    {
        [$date, $title, $types] = $fields;
        $row = new EventPlanRow($year);
        $row->title = trim((string) preg_replace('/\s+/u', ' ', $title));
        if ($row->title === '' || preg_match('/^' . self::DATE . '$/u', $date, $match, PREG_UNMATCHED_AS_NULL) !== 1) {
            return null;
        }

        if ($match['d'] !== null) {
            $row->startDate = $this->date($match['y'] ?? $year, $match['m'], $match['d']);
        } else {
            $endYear = $match['y2'] ?? $year;
            $row->startDate = $this->date($match['y1'] ?? $endYear, $match['m1'] ?? $match['m2'], $match['d1']);
            $row->endDate = $this->date($endYear, $match['m2'], $match['d2']);
            if ($row->endDate === null) {
                return null;
            }
            // over New Year: 28.12.-2.1.
            if ($match['y2'] === null && $match['m1'] !== null && $row->endDate < $row->startDate) {
                $row->endDate = $this->date((int) $endYear + 1, $match['m2'], $match['d2']);
            }
        }
        if ($row->startDate === null) {
            return null;
        }

        foreach (preg_split('/[\s,;]+/u', $types, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $shortcut) {
            $sportType = $sportTypes[mb_strtolower($shortcut)] ?? null;
            if ($sportType === null) {
                return null;
            }
            if (!$row->sportTypes->contains($sportType)) {
                $row->sportTypes->add($sportType);
            }
        }

        return $row;
    }

    private function date(int|string $year, ?string $month, ?string $day): ?DateTimeImmutable
    {
        return checkdate((int) $month, (int) $day, (int) $year)
            ? new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day))
            : null;
    }
}
