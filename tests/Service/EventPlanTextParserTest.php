<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Event;
use App\Entity\SportType;
use App\Model\EventPlan;
use App\Model\EventPlanRow;
use App\Repository\SportTypeRepository;
use App\Service\EventPlanTextParser;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EventPlanTextParserTest extends TestCase
{
    #[DataProvider('provideEvents')]
    public function testEvent(string $line, string $start, ?string $end, string $title, string $types): void
    {
        $plan = new EventPlan(2027, []);
        $result = $this->parser()->fill($plan, $line);

        $this->assertSame(['added' => 1, 'rest' => '', 'unread' => false, 'different' => false], $result);
        $row = array_first($plan->rows);
        $this->assertNotNull($row);
        $this->assertSame($start, $row->startDate?->format('Y-m-d'));
        $this->assertSame($end, $row->endDate?->format('Y-m-d'));
        $this->assertSame($title, $row->title);
        $shortcuts = $row->sportTypes->map(static fn (SportType $type): string => $type->getShortcut())->toArray();
        sort($shortcuts);
        $this->assertSame($types, implode(',', $shortcuts));
    }

    /** @return iterable<string, array{string, string, ?string, string, string}> */
    public static function provideEvents(): iterable
    {
        yield 'CSV' => ['6.1.,Trojkráľový výstup,P', '2027-01-06', null, 'Trojkráľový výstup', 'P'];
        yield 'CSV with quotes' => ['9.1.,"Javorový vrch, TK Javor","P, BUS"', '2027-01-09', null, 'Javorový vrch, TK Javor', 'BUS,P'];
        yield 'CSV without the last dot' => ['6.11,"Mikulčin vrch, Drietoma",P', '2027-11-06', null, 'Mikulčin vrch, Drietoma', 'P'];
        yield 'CSV with spaces' => ['1. 5. ,Zubria obora ,C', '2027-05-01', null, 'Zubria obora', 'C'];
        yield 'CSV with semicolons' => ['13.2.;Zimný zraz, Bojná;P,L', '2027-02-13', null, 'Zimný zraz, Bojná', 'L,P'];
        yield 'CSV without types' => ['13.2.,Zimný zraz,', '2027-02-13', null, 'Zimný zraz', ''];
        yield 'spreadsheet cells' => ["19.-20.3.\tExtrémna krížová cesta\tP,L", '2027-03-19', '2027-03-20', 'Extrémna krížová cesta', 'L,P'];
        yield 'days of one month' => ['10.-17.7.,Gotická cesta,"C,A"', '2027-07-10', '2027-07-17', 'Gotická cesta', 'A,C'];
        yield 'two months' => ['27.8.-5.9.,Poreč,P', '2027-08-27', '2027-09-05', 'Poreč', 'P'];
        yield 'over New Year' => ['28.12.-2.1.,Silvester,P', '2027-12-28', '2028-01-02', 'Silvester', 'P'];
        yield 'over New Year, year at the end' => ['28.12.-2.1.2028,Silvester,P', '2027-12-28', '2028-01-02', 'Silvester', 'P'];
        yield 'dates with spaces and year' => ["4.\u{a0}2. – 8. 2. 2027,Oravice,P L", '2027-02-04', '2027-02-08', 'Oravice', 'L,P'];
        yield 'types with slashes, lower case' => ['4.2.,Oravice,p/L/bus', '2027-02-04', null, 'Oravice', 'BUS,L,P'];
        yield 'cells without types' => ["4.2.\tOravice\t", '2027-02-04', null, 'Oravice', ''];
        yield 'number in the title' => ['4.12.,1000 schodov na Tribeč,P', '2027-12-04', null, '1000 schodov na Tribeč', 'P'];
        yield 'type letter ends the title' => ['12.6.,Cesta hrdinov SNP - etapa C,P', '2027-06-12', null, 'Cesta hrdinov SNP - etapa C', 'P'];
        yield 'type ends a title with a comma' => ['12.6.,"Cesta hrdinov SNP, etapa C",P', '2027-06-12', null, 'Cesta hrdinov SNP, etapa C', 'P'];
        yield 'quotes in CSV' => ['12.6.,"Chata ""Pod Tribečom""",P', '2027-06-12', null, 'Chata "Pod Tribečom"', 'P'];
        yield 'quotes in a spreadsheet cell' => ["12.6.\tChata \"Pod Tribečom\"\tP", '2027-06-12', null, 'Chata "Pod Tribečom"', 'P'];
    }

    #[DataProvider('provideOtherLines')]
    public function testOtherLineStays(string $line): void
    {
        $plan = new EventPlan(2027, []);
        $result = $this->parser()->fill($plan, "\r\n,,\r\n" . $line . "\r\n");

        $this->assertSame(['added' => 0, 'rest' => $line, 'unread' => true, 'different' => false], $result);
        $this->assertSame([], $plan->rows);
    }

    /** @return iterable<string, array{string}> */
    public static function provideOtherLines(): iterable
    {
        yield 'heading' => [',Plán činnosti na rok 2027,'];
        yield 'note' => ['"Poznámka: P – pešo, L – lyže,",,'];
        yield 'no such day' => ['31.2.,Neexistuje,P'];
        yield 'unknown type in CSV' => ['3.4.,Neznámy typ,"P,XYZ"'];
        yield 'types joined by a dash' => ['3.4.,Oravice,P – L'];
        yield 'no title' => ['3.4.,,P'];
        yield 'dash for a title' => ['3.4.,-,P'];
        yield 'no cell for types' => ['3.4.,Oravice P'];
        yield 'title with a comma without quotes' => ['3.4.,Ostrý vrch, Králiky,P'];
        yield 'quotes that do not end' => ['3.4.,Oravice,"P,'];
        yield 'numbered cells' => ["1.\t6.1.\tTrojkráľový výstup\tP"];
        yield 'number before the date' => ['1. 6. 1.,Trojkráľový výstup,P'];
        yield 'number before a range' => ['1. 4. 2. – 8. 2.,Oravice,P'];
        yield 'two-digit year' => ['6. 1. 27,Trojkráľový výstup,P'];
        yield 'end before the start' => ['7.-3.2.,Oravice,P'];
        yield 'plain text' => ['4. 2. – 8. 2. Oravice P, L'];
        yield 'plain text, comma after the date' => ['3.-7.2., Oravice P, L'];
        yield 'plain text with commas' => ['26. 9. Ostrý vrch, Králiky, BUS'];
        yield 'plain text, numbered' => ['1. 6. 1. Trojkráľový výstup P'];
        yield 'plain text, dash' => ['4.2. Oravice P – L'];
    }

    public function testEventInTheTable(): void
    {
        $parser = $this->parser();
        $plan = new EventPlan(2027, []);
        $parser->fill($plan, '3.-7.2.,Oravice,"P,L"');

        $same = $parser->fill($plan, '3.-7.2.;Oravice;L,P');
        $this->assertSame(['added' => 0, 'rest' => '', 'unread' => false, 'different' => false], $same);

        foreach (['3.-8.2.,Oravice,"P,L"', '3.-7.2.,Oravice,P'] as $line) {
            $this->assertSame(['added' => 0, 'rest' => $line, 'unread' => false, 'different' => true], $parser->fill($plan, $line));
        }
        $this->assertCount(1, $plan->rows);
    }

    public function testEventMarkedForRemovalIsReplaced(): void
    {
        $event = new Event()->setTitle('Oravice')->setStartDate(new DateTimeImmutable('2027-02-03'));
        $row = new EventPlanRow(2027, $event);
        $row->remove = true;
        $plan = new EventPlan(2027, []);
        $plan->addRow($row);

        $this->assertSame(1, $this->parser()->fill($plan, '3.-7.2.,Oravice,P')['added']);
        $this->assertCount(2, $plan->rows);
    }

    private function parser(): EventPlanTextParser
    {
        $types = array_map(static fn (string $shortcut): SportType => new SportType()->setShortcut($shortcut), ['P', 'L', 'C', 'BUS', 'A']);
        $repository = $this->createStub(SportTypeRepository::class);
        $repository->method('findAll')->willReturn($types);

        return new EventPlanTextParser($repository);
    }
}
