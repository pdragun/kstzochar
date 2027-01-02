<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\SportType;
use App\Model\EventPlan;
use App\Model\EventPlanRow;
use App\Repository\SportTypeRepository;
use DateTimeImmutable;

/**
 * Fills a year's plan from table rows, one event per line with the date, title and transport types in cells of their
 * own: CSV, such as "3.-7.2.,Oravice,"P,L"", or cells copied from a spreadsheet (tabs). Any other line stays in the text,
 * which the form shows again. Plain text ("3.-7.2. Oravice P, L") is such a line on purpose: nothing in it marks where
 * the title ends, so reading it means guessing.
 */
final readonly class EventPlanTextParser
{
    /** A longer event is rather a misread date, such as "1. 3.-7.5." with the line's number in front */
    private const int MAX_DAYS = 31;

    public function __construct(private SportTypeRepository $sportTypeRepository)
    {
    }

    /**
     * Add the events of the text to the plan's rows; nothing is saved
     * @return array{added: int, rest: string, unread: bool, different: bool} The lines that weren't added, and why:
     * unread ones, or events the plan has on that day with another end or other transport types
     */
    public function fill(EventPlan $plan, string $text): array
    {
        $sportTypes = [];
        foreach ($this->sportTypeRepository->findAll() as $sportType) {
            $sportTypes[$sportType->getShortcut()] = $sportType;
        }

        $plan->dropEmptyRows();
        $added = 0;
        $rest = [];
        $unread = $different = false;
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            if (preg_match('/[^\s,;"]/u', $line) !== 1) {
                continue;
            }
            $row = $this->parse(str_replace("\u{a0}", ' ', $line), $plan->year, $sportTypes);
            $same = $row === null ? null : $plan->findSameEvent($row);
            if ($row === null) {
                $unread = true;
                $rest[] = $line;
            } elseif ($same === null) {
                $plan->addRow($row);
                $added++;
            } elseif (!$same->hasSameDetails($row)) {
                $different = true;
                $rest[] = $line;
            }
        }

        return ['added' => $added, 'rest' => implode("\n", $rest), 'unread' => $unread, 'different' => $different];
    }

    /** @param array<string, SportType> $sportTypes By shortcut */
    private function parse(string $line, int $year, array $sportTypes): ?EventPlanRow
    {
        foreach (["\t", ';', ','] as $separator) {
            $cells = self::cells($line, $separator);
            $row = new EventPlanRow($year);
            if (count($cells) < 3 || !$this->setDates($row, $cells[0], $year)) {
                continue;
            }
            $row->title = (string) preg_replace('/\s+/u', ' ', $cells[1]);

            return preg_match('/[\p{L}\p{N}]/u', $row->title) === 1
                && $this->setSportTypes($row, implode(',', array_slice($cells, 2)), $sportTypes) ? $row : null;
        }

        return null;
    }

    /**
     * The line's cells, none if it isn't a table row. A program writes no space after a comma or semicolon between
     * cells, so "3.-7.2., Oravice P, L" is a sentence.
     * @return list<string>
     */
    private static function cells(string $line, string $separator): array
    {
        $unquoted = $separator === "\t" ? '[^"\t][^\t]*' : '[^"\s' . $separator . '][^' . $separator . ']*';
        $cell = '(?:"(?:[^"]|"")*+"|' . $unquoted . '|)';
        if (preg_match('/^' . $cell . '(?:' . $separator . $cell . ')+$/u', $line) !== 1) {
            return [];
        }

        return array_map(static fn (?string $value): string => trim((string) $value), str_getcsv($line, $separator, '"', ''));
    }

    /** @param array<string, SportType> $sportTypes */
    private function setSportTypes(EventPlanRow $row, string $types, array $sportTypes): bool
    {
        $byLowerCase = array_change_key_case($sportTypes);
        foreach (preg_split('/[\s,;\/+]+/u', $types, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $type) {
            $sportType = $byLowerCase[strtolower($type)] ?? null;
            if ($sportType === null) {
                return false;
            }
            if (!$row->sportTypes->contains($sportType)) {
                $row->sportTypes->add($sportType);
            }
        }

        return true;
    }

    private function setDates(EventPlanRow $row, string $date, int $year): bool
    {
        if (preg_match('/^' . self::datePattern($year) . '$/u', $date, $match, PREG_UNMATCHED_AS_NULL) !== 1) {
            return false;
        }
        if ($match['d'] !== null) {
            $row->startDate = self::date($match['y'] ?? $year, $match['m'], $match['d']);

            return $row->startDate !== null;
        }

        $endYear = (int) ($match['y2'] ?? $match['y1'] ?? $year);
        $startYear = (int) ($match['y1'] ?? $endYear);
        $startMonth = $match['m1'] ?? $match['m2'];
        // over New Year, with a year at one end at most: 28.12.-2.1. or 28.12.-2.1.2028
        if ((int) $startMonth === 12 && (int) $match['m2'] === 1 && $startYear === $endYear) {
            $match['y2'] === null ? $endYear++ : $startYear--;
        }
        $row->startDate = self::date($startYear, $startMonth, $match['d1']);
        $row->endDate = self::date($endYear, $match['m2'], $match['d2']);

        return $row->startDate !== null
            && $row->endDate !== null
            && $row->startDate <= $row->endDate
            && $row->startDate->diff($row->endDate)->days <= self::MAX_DAYS;
    }

    /** "3.-7.2.", "27.8.-5.9.", "4. 2. – 8. 2." or "6.1.", also without the last dot; the year is the plan's or next to it */
    private static function datePattern(int $year): string
    {
        $years = sprintf('(?:%d|%d|%d)', $year - 1, $year, $year + 1);

        return '(?:(?<d1>\d{1,2})(?:\.\s*(?<m1>\d{1,2}))?\.?(?:\s*(?<y1>' . $years . '))?\s*[-–—]\s*'
            . '(?<d2>\d{1,2})\.\s*(?<m2>\d{1,2})\.?(?:\s*(?<y2>' . $years . '))?'
            . '|(?<d>\d{1,2})\.\s*(?<m>\d{1,2})\.?(?:\s*(?<y>' . $years . '))?)';
    }

    private static function date(int|string $year, ?string $month, ?string $day): ?DateTimeImmutable
    {
        return checkdate((int) $month, (int) $day, (int) $year)
            ? new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day))
            : null;
    }
}
