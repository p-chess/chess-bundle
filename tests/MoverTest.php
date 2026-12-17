<?php

namespace PChess\ChessBundle\Tests;

use PChess\Chess\Chess;
use PChess\ChessBundle\Mover;
use PHPUnit\Framework\TestCase;

final class MoverTest extends TestCase
{
    public function testGetAllowedMoves(): void
    {
        self::assertNotNull(Mover::getAllowedMoves(new Chess()));
    }

    public function testGetHistoryStringsAndEntries(): void
    {
        $chess = new Chess();
        $chess->move('e4');
        $chess->move('e5');
        $strings = Mover::getHistoryStrings($chess);
        self::assertCount(2, $strings);

        $history = Mover::getHistoryEntries($strings);
        self::assertCount(2, $history->getEntries());
        self::assertSame($strings, Mover::getHistoryStrings(new Chess(null, $history)));

        $original = $chess->getHistory()->get(1);
        $entry = $history->get(1);
        self::assertSame((string) $original->move, (string) $entry->move);
        self::assertSame($original->hash, $entry->hash);
        self::assertSame($original->before->kings, $entry->before->kings);
        self::assertSame($original->before->castling, $entry->before->castling);
        self::assertSame($original->before->moveNumber, $entry->before->moveNumber);
    }

    public function testRestoredHistoryCanBeUndone(): void
    {
        $chess = new Chess();
        $chess->move('e4');
        $chess->move('e5');
        $restored = new Chess($chess->fen(), Mover::getHistoryEntries(Mover::getHistoryStrings($chess)));
        $restored->undo();
        $restored->undo();
        self::assertSame((new Chess())->fen(), $restored->fen());
    }

    public function testRestoreKeepsValidHistory(): void
    {
        $chess = new Chess();
        $chess->move('e4');
        $chess->move('e5');
        $strings = Mover::getHistoryStrings($chess);

        $restored = Mover::restore($chess->fen(), $strings);
        self::assertSame($strings, Mover::getHistoryStrings($restored));
        self::assertSame($chess->fen(), $restored->fen());
    }

    /**
     * @return iterable<string, array{\Closure(string): string}>
     */
    public static function provideLegacyHashes(): iterable
    {
        yield 'truncated by 1.5' => [static fn (string $hash): string => \substr($hash, 1, -1)];
        // a stand-in: one distinct non-hash value per position, as 1.2 stored
        yield '1.2 position' => [static fn (string $hash): string => 'position '.$hash];
        yield 'missing' => [static fn (string $hash): string => ''];
    }

    /**
     * The game is saved in the legacy format after one cycle of knight moves,
     * then two more cycles bring the start position back for the third time.
     *
     * @param \Closure(string): string $legacy
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('provideLegacyHashes')]
    public function testRestoreRebuildsLegacyHashes(\Closure $legacy): void
    {
        $cycle = ['Nf3', 'Nf6', 'Ng1', 'Ng8'];
        $chess = new Chess();
        foreach ($cycle as $san) {
            $chess->move($san);
        }
        $strings = Mover::getHistoryStrings($chess);
        $stored = \array_map(static function (string $string) use ($legacy): string {
            $parts = \explode('|', $string);
            $parts[9] = $legacy($parts[9]);

            return \implode('|', $parts);
        }, $strings);

        $plain = new Chess($chess->fen(), Mover::getHistoryEntries($stored));
        $restored = Mover::restore($chess->fen(), $stored);
        self::assertSame($strings, Mover::getHistoryStrings($restored));
        self::assertSame($chess->fen(), $restored->fen());
        foreach ([...$cycle, ...$cycle] as $san) {
            $plain->move($san);
            $restored->move($san);
        }
        self::assertFalse($plain->inThreefoldRepetition());
        self::assertTrue($restored->inThreefoldRepetition());
    }

    public function testRestoreKeepsStoredHistoryWhenNotReplayable(): void
    {
        $chess = new Chess();
        $chess->move('e4');
        $parts = \explode('|', Mover::getHistoryStrings($chess)[0]);
        $parts[9] = '';
        $stored = [\implode('|', $parts)];
        // a fen that the move cannot lead to
        $fen = '4k3/8/8/8/8/8/8/4K3 b - - 0 1';

        $restored = Mover::restore($fen, $stored);
        self::assertSame($fen, $restored->fen());
        self::assertCount(1, $restored->getHistory()->getEntries());
    }
}
