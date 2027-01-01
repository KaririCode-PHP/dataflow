<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Sink;

use KaririCode\DataFlow\Configuration\CsvDialect;

/**
 * Finds where the last whole row of a CSV text ends, when the dialect has an
 * escape character.
 *
 * fputcsv() doubles an enclosure in a cell, except behind the escape
 * character, and closes a cell without looking at it. So an enclosure behind
 * the escape character is a part of the cell or its end, and only what
 * follows tells which: every reading that fputcsv() could have written goes
 * on, until one is left. When two are left at the end, the one wins whose rows
 * have the number of columns of the file. If that does not tell, a last row
 * that may be cut counts as cut, because a resumed run writes it again.
 *
 * A line that no reading explains was written by another program. It counts as
 * a whole row.
 *
 * Preconditions: read() gets the text in order, from the start of a row.
 *
 * Thread-safety: one text at a time.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Configuration\CsvDialect;
 * use KaririCode\DataFlow\Core\Sink\CsvRowEnds;
 *
 * $rows = new CsvRowEnds(new CsvDialect(escape: '\\'), columns: 2, from: 0);
 * $rows->read("1,\"C:\\\"\n");   // the cell ends in a backslash
 * $rows->read("2,\"cut in a\n");
 *
 * assert($rows->end() === 8);
 * ```
 *
 * References: ADR-023.
 *
 * @see https://www.php.net/manual/en/function.fputcsv.php
 * @since 8.3.0
 *
 * @internal
 */
final class CsvRowEnds
{
    /** Where a reading stands: what it has read of the row that it is in. */
    private const int CELL_BEGINS = 0;
    private const int BARE        = 1;
    private const int ENCLOSED    = 2;
    private const int ESCAPED     = 3;
    private const int ENCLOSURE   = 4;
    private const int CLOSED      = 5;

    /** State => what follows => the states after it: none when fputcsv() does not write that, two when it may mean either. */
    private const array AFTER = [
        self::CELL_BEGINS => ['separator' => [self::CELL_BEGINS], 'enclosure' => [self::ENCLOSED], 'escape' => [self::BARE], 'return' => [self::BARE], 'end' => [self::CELL_BEGINS], 'text' => [self::BARE]],
        self::BARE        => ['separator' => [self::CELL_BEGINS], 'enclosure' => [], 'escape' => [self::BARE], 'return' => [self::BARE], 'end' => [self::CELL_BEGINS], 'text' => [self::BARE]],
        self::ENCLOSED    => ['separator' => [self::ENCLOSED], 'enclosure' => [self::ENCLOSURE], 'escape' => [self::ESCAPED], 'return' => [self::ENCLOSED], 'end' => [self::ENCLOSED], 'text' => [self::ENCLOSED]],
        self::ESCAPED     => ['separator' => [self::ENCLOSED], 'enclosure' => [self::ENCLOSED, self::CLOSED], 'escape' => [self::ESCAPED], 'return' => [self::ENCLOSED], 'end' => [self::ENCLOSED], 'text' => [self::ENCLOSED]],
        self::ENCLOSURE   => ['separator' => [self::CELL_BEGINS], 'enclosure' => [self::ENCLOSED], 'escape' => [], 'return' => [self::CLOSED], 'end' => [self::CELL_BEGINS], 'text' => []],
        self::CLOSED      => ['separator' => [self::CELL_BEGINS], 'enclosure' => [], 'escape' => [], 'return' => [self::CLOSED], 'end' => [self::CELL_BEGINS], 'text' => []],
    ];

    /** @var array<string, string> byte => what it is */
    private readonly array $signs;

    /** @var non-empty-string */
    private readonly string $token;

    /** @var array<int, array{last: int, end: int, cells: int, odd: int}> state => where the last whole row begins and ends, the cells of the row after it, and the rows with another number of columns */
    private array $readings;

    private int $at;

    /** The end of the whole rows before the line that no reading explains. */
    private int $unexplained;

    /** @param int|null $columns of the file; null when nobody knows */
    public function __construct(CsvDialect $dialect, private readonly ?int $columns, int $from)
    {
        $this->signs       = [$dialect->separator => 'separator', $dialect->enclosure => 'enclosure', $dialect->escape => 'escape', "\r" => 'return', "\n" => 'end'];
        $special           = preg_quote($dialect->separator . $dialect->enclosure . $dialect->escape, '~') . '\r\n';
        $this->token       = "~[^{$special}]++|.~s";
        $this->readings    = [self::CELL_BEGINS => ['last' => $from, 'end' => $from, 'cells' => 1, 'odd' => 0]];
        $this->at          = $from;
        $this->unexplained = $from;
    }

    public function read(string $line): void
    {
        preg_match_all($this->token, $line, $tokens);
        $before            = $this->at;
        $this->unexplained = $this->end();

        foreach ($tokens[0] as $token) {
            $this->at += strlen($token);
            $this->follow($this->signs[$token] ?? 'text');
        }

        if ($this->readings === [] && str_ends_with($line, "\n")) {
            $this->readings = [self::CELL_BEGINS => ['last' => $before, 'end' => $this->at, 'cells' => 1, 'odd' => 0]];
        }
    }

    public function end(): int
    {
        return array_reduce($this->readings, self::likelier(...))['end'] ?? $this->unexplained;
    }

    private function follow(string $sign): void
    {
        $next = [];

        foreach ($this->readings as $state => $reading) {
            foreach (self::AFTER[$state][$sign] ?? [] as $after) {
                $next[$after] = self::likelier($next[$after] ?? null, $after === self::CELL_BEGINS ? $this->past($sign, $reading) : $reading);
            }
        }

        $this->readings = $next;
    }

    /**
     * @param array{last: int, end: int, cells: int, odd: int} $reading of a cell that ends with $sign
     *
     * @return array{last: int, end: int, cells: int, odd: int}
     */
    private function past(string $sign, array $reading): array
    {
        if ($sign === 'separator') {
            return ['last' => $reading['last'], 'end' => $reading['end'], 'cells' => $reading['cells'] + 1, 'odd' => $reading['odd']];
        }

        $isOdd = $this->columns !== null && $this->columns !== $reading['cells'];

        return ['last' => $reading['end'], 'end' => $this->at, 'cells' => 1, 'odd' => $reading['odd'] + ($isOdd ? 1 : 0)];
    }

    /**
     * @param array{last: int, end: int, cells: int, odd: int}|null $one
     * @param array{last: int, end: int, cells: int, odd: int}      $other
     *
     * @return array{last: int, end: int, cells: int, odd: int}
     */
    private static function likelier(?array $one, array $other): array
    {
        if ($one === null || $one['odd'] !== $other['odd']) {
            return $one === null || $other['odd'] < $one['odd'] ? $other : $one;
        }

        [$fewer, $more] = $one['end'] < $other['end'] ? [$one, $other] : [$other, $one];

        // One row tells them apart: it may be the beginning of a longer one. More rows than that are no accident.
        return $more['last'] === $fewer['end'] ? $fewer : $more;
    }
}
