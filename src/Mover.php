<?php

namespace PChess\ChessBundle;

use PChess\Chess\Board;
use PChess\Chess\Chess;
use PChess\Chess\Entry;
use PChess\Chess\History;
use PChess\Chess\Move;
use PChess\Chess\Piece;
use PChess\Chess\Position;

final class Mover
{
    /**
     * Get an array of moves with starting squares as keys.
     *
     * @return array<string, array<int, string>>
     */
    public static function getAllowedMoves(Chess $chess, ?string $from = null): array
    {
        $moves = $chess->moves(null === $from ? null : Board::SQUARES[$from] ?? null);
        $return = [];
        foreach ($moves as $move) {
            $return[$move->from][] = (string) $move->san;
        }

        return $return;
    }

    /**
     * Transform history entries into simplified strings.
     * Useful to store entries in a simple_array Doctrine field.
     *
     * @return array<int, string>
     */
    public static function getHistoryStrings(Chess $chess): array
    {
        return \array_map(
            static fn (Entry $entry): string => self::entryToString($entry),
            $chess->getHistory()->getEntries()
        );
    }

    /**
     * Revert the results of self::getHistoryStrings().
     *
     * @param array<int, string> $strings
     */
    public static function getHistoryEntries(array $strings): History
    {
        return new History(\array_map(
            static fn (string $entry): Entry => self::stringToEntry($entry),
            $strings
        ));
    }

    /**
     * Build a Chess object back from its fen and the result of self::getHistoryStrings().
     * Histories stored before 1.6 hold no valid hash, which breaks threefold repetition:
     * the moves are replayed to rebuild it, and the next save stores the right one.
     *
     * @param array<int, string> $strings
     */
    public static function restore(?string $fen, array $strings): Chess
    {
        $chess = new Chess($fen, self::getHistoryEntries($strings));
        $valid = true;
        foreach ($chess->getHistory()->getEntries() as $entry) {
            if (null === $entry->hash || 1 !== \preg_match('/^[0-9a-f]{16}$/', $entry->hash)) {
                $valid = false;
                break;
            }
        }
        if ($valid) {
            return $chess;
        }

        $end = $chess->fen();
        $moves = [];
        while (null !== $move = $chess->undo()) {
            $moves[] = ['from' => $move->from, 'to' => $move->to, 'promotion' => $move->promotion];
        }
        $replay = new Chess($chess->fen());
        foreach (\array_reverse($moves) as $move) {
            if (null === $replay->move($move)) {
                break;
            }
        }
        if ($replay->fen() !== $end || \count($replay->getHistory()->getEntries()) !== \count($strings)) {
            // not replayable: keep the history as stored, only repetitions are missed
            return new Chess($fen, self::getHistoryEntries($strings));
        }

        return $replay;
    }

    /**
     * Get a string from an Entry.
     * The layout is the 1.2 one, so stored histories keep loading.
     */
    private static function entryToString(Entry $entry): string
    {
        $before = $entry->before;
        $parts = [
            $entry->move->turn,
            $entry->move->flags,
            $entry->move->piece->getType(),
            $entry->move->piece->getColor(),
            $entry->move->fromSquare,
            $entry->move->toSquare,
            $entry->move->captured,
            $entry->move->promotion,
            $entry->move->san,
            $entry->hash,
            $before->kings[Piece::WHITE] ?? null,
            $before->kings[Piece::BLACK] ?? null,
            $before->castling[Piece::WHITE] ?? 0,
            $before->castling[Piece::BLACK] ?? 0,
            $before->epSquare,
            $before->halfMoves,
            $before->moveNumber,
        ];

        return \implode('|', $parts);
    }

    /**
     * Re-build Entry object from a string built using self::entryToString().
     */
    private static function stringToEntry(string $string): Entry
    {
        $parts = \explode('|', $string);
        $piece = new Piece($parts[2], $parts[3]);
        $captured = '' === $parts[6] ? null : $parts[6];
        $promotion = '' === $parts[7] ? null : $parts[7];
        $epSquare = '' === $parts[14] ? null : (int) $parts[14];
        $move = new Move($parts[0], (int) $parts[1], $piece, (int) $parts[4], (int) $parts[5], $captured, $promotion);
        $move->san = $parts[8];

        // the board is never read when rewinding: only the scalar state is
        $before = new Position(
            new Board(),
            $move->turn,
            [Piece::WHITE => self::nullableInt($parts[10]), Piece::BLACK => self::nullableInt($parts[11])],
            [Piece::WHITE => (int) $parts[12], Piece::BLACK => (int) $parts[13]],
            $epSquare,
            (int) $parts[15],
            (int) $parts[16],
        );
        // histories stored before 1.6 hold a 1.2 position string or a truncated hash here: see self::restore()
        $hash = '' === $parts[9] ? null : $parts[9];

        return new Entry($move, $before, null, $hash);
    }

    private static function nullableInt(string $value): ?int
    {
        return '' === $value ? null : (int) $value;
    }
}
