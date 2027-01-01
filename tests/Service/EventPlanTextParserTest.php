<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\SportType;
use App\Repository\SportTypeRepository;
use App\Service\EventPlanTextParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EventPlanTextParserTest extends TestCase
{
    #[DataProvider('provideEvents')]
    public function testEvent(string $line, string $start, ?string $end, string $title, string $types): void
    {
        $result = $this->parser()->parse($line, 2027);

        $this->assertSame('', $result['rest']);
        $this->assertCount(1, $result['rows']);
        $row = $result['rows'][0];
        $this->assertSame($start, $row->startDate?->format('Y-m-d'));
        $this->assertSame($end, $row->endDate?->format('Y-m-d'));
        $this->assertSame($title, $row->title);
        $this->assertSame($types, implode(',', $row->sportTypes->map(static fn (SportType $type): string => $type->getShortcut())->toArray()));
    }

    /** @return iterable<string, array{string, string, ?string, string, string}> */
    public static function provideEvents(): iterable
    {
        yield 'CSV' => ['6.1.,Trojkráľový výstup,P', '2027-01-06', null, 'Trojkráľový výstup', 'P'];
        yield 'CSV with quotes' => ['9.1.,"Javorový vrch, TK Javor","P, BUS"', '2027-01-09', null, 'Javorový vrch, TK Javor', 'P,BUS'];
        yield 'CSV without the last dot' => ['6.11,"Mikulčin vrch, Drietoma",P', '2027-11-06', null, 'Mikulčin vrch, Drietoma', 'P'];
        yield 'CSV with spaces' => ['1. 5. , Zubria obora ,C', '2027-05-01', null, 'Zubria obora', 'C'];
        yield 'CSV with semicolons' => ['13.2.;Zimný zraz, Bojná;P,L', '2027-02-13', null, 'Zimný zraz, Bojná', 'P,L'];
        yield 'CSV without types' => ['13.2.,Zimný zraz,', '2027-02-13', null, 'Zimný zraz', ''];
        yield 'spreadsheet cells' => ["19.-20.3.\tExtrémna krížová cesta\tP,L", '2027-03-19', '2027-03-20', 'Extrémna krížová cesta', 'P,L'];
        yield 'days of one month' => ['10.-17.7.,Gotická cesta,"C,A"', '2027-07-10', '2027-07-17', 'Gotická cesta', 'C,A'];
        yield 'two months' => ['27.8.-5.9.,Poreč,P', '2027-08-27', '2027-09-05', 'Poreč', 'P'];
        yield 'over New Year' => ['28.12.-2.1.,Silvester,P', '2027-12-28', '2028-01-02', 'Silvester', 'P'];
        yield 'plain text' => ["4.\u{a0}2. – 8. 2. Oravice P, L", '2027-02-04', '2027-02-08', 'Oravice', 'P,L'];
        yield 'plain text with commas' => ['26. 9. 2027 Ostrý vrch, Králiky, BUS', '2027-09-26', null, 'Ostrý vrch, Králiky', 'BUS'];
        yield 'plain text without types' => ['4.12. 53. výstup na Tribeč', '2027-12-04', null, '53. výstup na Tribeč', ''];
    }

    public function testOtherLinesStay(): void
    {
        $lines = [
            ',Plán činnosti na rok 2027,',
            '31.2.,Neexistuje,P',
            '3.4.,Neznámy typ,"P,XYZ"',
            '3.4.,,P',
            '"Poznámka: P – pešo, L – lyže,",,',
        ];
        $result = $this->parser()->parse(implode("\r\n", [$lines[0], ',,', '', ...array_slice($lines, 1)]), 2027);

        $this->assertSame([], $result['rows']);
        $this->assertSame(implode("\n", $lines), $result['rest']);
    }

    private function parser(): EventPlanTextParser
    {
        $types = array_map(static fn (string $shortcut): SportType => new SportType()->setShortcut($shortcut), ['P', 'L', 'C', 'BUS', 'A']);
        $repository = $this->createStub(SportTypeRepository::class);
        $repository->method('findAll')->willReturn($types);

        return new EventPlanTextParser($repository);
    }
}
