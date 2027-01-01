<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\SportType;
use App\Model\EventPlan;
use App\Model\EventPlanRow;
use App\Repository\SportTypeRepository;
use DateTimeImmutable;

/**
 * Fills a year's plan from text, one event per line: date, title, transport types. The line is CSV, cells copied from a
 * spreadsheet (tabs) or plain text, such as "3.-7.2.,Oravice,"P,L"" or "4. 2. – 8. 2. Oravice P, L". A line that could
 * mean something else isn't guessed: it stays in the text, which the form shows again.
 */
final readonly class EventPlanTextParser
{
    /** Between transport types */
    private const string SEPARATOR = '[\s,;\/+]';

    /** A longer event is rather a misread line, such as "1. 3.-7.5." with the line's number in front */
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
        $datePattern = self::datePattern($year);
        $shortcut = '(?:' . implode('|', array_map(static fn (int|string $key): string => preg_quote((string) $key, '/'), array_keys($sportTypes))) . ')';

        foreach (["\t", ';', ','] as $separator) {
            $cells = array_map(static fn (?string $cell): string => trim((string) $cell), str_getcsv($line, $separator, '"', ''));
            if (count($cells) < 2 || preg_match('/^' . $datePattern . '$/u', $cells[0]) !== 1) {
                continue;
            }
            // "3.-7.2., Oravice P, L" is plain text with a comma after the date
            if ($separator !== "\t" && (count($cells) === 2 || preg_match('/\s' . $shortcut . '$/u', $cells[1]) === 1)) {
                return $this->plainText($cells[0], implode(', ', array_slice($cells, 1)), $year, $sportTypes, $shortcut);
            }

            return $this->row($cells[0], $cells[1], implode(',', array_slice($cells, 2)), $year, $sportTypes);
        }

        if (preg_match('/^\s*(?<date>' . $datePattern . ')(?<gap>[\s\-–—:,;]*)(?<text>.+)$/u', $line, $match) !== 1) {
            return null;
        }
        // "3.2. - 7. Oravice" is a range in a form that isn't known
        if (preg_match('/[\-–—]/u', $match['gap']) === 1 && ctype_digit($match['text'][0])) {
            return null;
        }

        return $this->plainText($match['date'], $match['text'], $year, $sportTypes, $shortcut);
    }

    /** @param array<string, SportType> $sportTypes */
    private function plainText(string $date, string $text, int $year, array $sportTypes, string $shortcut): ?EventPlanRow
    {
        $title = rtrim($text, " \t,;");
        $types = [];
        // only the exact shortcuts count, so that a title's last word isn't taken for one
        while (preg_match('/^(?<title>.*?)(?:^|' . self::SEPARATOR . '+)(?<type>' . $shortcut . ')$/u', $title, $match) === 1) {
            $types[] = $match['type'];
            $title = $match['title'];
        }
        // in lower case only a list: one "a" or "s" is a word
        if ($types === [] && preg_match('/^(?<title>.+?)\s+(?<types>' . $shortcut . '(?:\s*[,;\/+]\s*' . $shortcut . ')+)$/iu', $title, $match) === 1) {
            return $this->row($date, $match['title'], $match['types'], $year, $sportTypes);
        }
        // "Oravice P, XYZ": a list with a type that isn't known
        if (preg_match('/(?:^|' . self::SEPARATOR . ')' . $shortcut . self::SEPARATOR . '+\p{Lu}{1,4}$/u', $title) === 1) {
            return null;
        }

        return $this->row($date, $title, implode(',', $types), $year, $sportTypes);
    }

    /** @param array<string, SportType> $sportTypes */
    private function row(string $date, string $title, string $types, int $year, array $sportTypes): ?EventPlanRow
    {
        $row = new EventPlanRow($year);
        $row->title = (string) preg_replace(['/^[\s\-–—:,;]+|[\s\-–—:,;]+$/u', '/\s+/u'], ['', ' '], $title);
        if ($row->title === '' || !$this->setDates($row, $date, $year)) {
            return null;
        }

        $byLowerCase = array_change_key_case($sportTypes);
        foreach (preg_split('/' . self::SEPARATOR . '+/u', $types, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $type) {
            $sportType = $byLowerCase[strtolower($type)] ?? null;
            if ($sportType === null) {
                return null;
            }
            if (!$row->sportTypes->contains($sportType)) {
                $row->sportTypes->add($sportType);
            }
        }

        return $row;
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

    /**
     * "3.-7.2.", "27.8.-5.9.", "4. 2. – 8. 2." or "6.1.", also without the last dot. Only the plan's year and those next
     * to it are years, so "4.12. 1000 schodov" keeps its number; "6.1.27" and "1. 6.1." are no dates.
     */
    private static function datePattern(int $year): string
    {
        $years = sprintf('(?:%d|%d|%d)(?!\d)', $year - 1, $year, $year + 1);

        return '(?:(?<d1>\d{1,2}+)(?:\.\s*(?<m1>\d{1,2}+))?\.?+(?:\s*(?<y1>' . $years . '))?\s*[-–—]\s*'
            . '(?<d2>\d{1,2}+)\.\s*(?<m2>\d{1,2}+)\.?+(?:\s*(?<y2>' . $years . '))?'
            . '|(?<d>\d{1,2}+)\.\s*(?<m>\d{1,2}+)\.?+(?:\s*(?<y>' . $years . '))?)(?![\d.])';
    }

    private static function date(int|string $year, ?string $month, ?string $day): ?DateTimeImmutable
    {
        return checkdate((int) $month, (int) $day, (int) $year)
            ? new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day))
            : null;
    }
}
