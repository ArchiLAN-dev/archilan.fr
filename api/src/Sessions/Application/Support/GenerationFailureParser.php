<?php

declare(strict_types=1);

namespace App\Sessions\Application\Support;

/**
 * Parses the stderr of a failed Archipelago generation (reported by the orchestrateur through
 * the `session.crashed` webhook) into per-slot findings, plus a log cleaned of known noise.
 *
 * Recognized patterns, in priority order (story 9.40):
 *  1. AutoWorld marker "Exception in <bound method ...> for player N, named {slot}." - the
 *     message is the last exception line of the traceback preceding the marker;
 *  2. player-file errors from Generate.py "N. File {slot}.yaml document #d (...) is invalid." -
 *     the yaml file stem is the slot name;
 *  3. fallback: the last "SomeError: ..." line of the log, unattributed.
 *
 * Stripped noise: `DEBUG ` lines and the "Warning: pip install failed" blocks (client-only
 * dependencies can never install in the sealed generation container - always benign).
 */
final class GenerationFailureParser
{
    /**
     * Machine-readable failure record emitted last on stderr by generate_multiworld.py
     * (story 9.43): `###ARCHILAN-FAILURE### {"type":…,"message":…,"slot":…,"world":…}`.
     * It is authoritative - the text heuristics below only serve older images and crashes
     * that kill the interpreter before the record is printed.
     */
    private const string FAILURE_SENTINEL = '###ARCHILAN-FAILURE###';

    private const string ENVELOPE_PATTERN = '/^generate_multiworld\.py exited \d+:\s*/';
    private const string EXCEPTION_LINE_PATTERN = '/^(?:[A-Za-z_][A-Za-z0-9_.]*)?(?:Error|Exception): .+$/';
    /** Same, but also matches a header whose message is empty (multi-line message on the lines below). */
    private const string EXCEPTION_HEADER_PATTERN = '/^((?:[A-Za-z_][A-Za-z0-9_.]*)?(?:Error|Exception)):\s*(.*)$/';
    private const string PLAYER_MARKER_PATTERN = '/^Exception in .+ for player \d+, named (\S+)\.\s*$/';
    private const string PLAYER_FILE_PATTERN = '/^\d+\. File (\S+)\.yaml document #\d+ .*is invalid\./';

    /** Bounds for a message rebuilt from continuation lines (worlds print decorated blocks). */
    private const int MAX_CONTINUATION_LINES = 5;
    private const int MAX_MESSAGE_LENGTH = 500;

    private function __construct()
    {
    }

    public static function parse(?string $reason): GenerationFailureReport
    {
        $text = trim($reason ?? '');
        $text = preg_replace(self::ENVELOPE_PATTERN, '', $text) ?? $text;

        $lines = self::stripNoise($text);
        $cleanedLog = implode("\n", $lines);

        $findings = [...self::playerMarkerFindings($lines), ...self::playerFileFindings($lines)];

        // The generator told us exactly what failed: its record wins over any heuristic.
        // When it could not name a slot (a failure outside a world hook), the text pass
        // still provides the attribution.
        $structured = self::structuredFinding($text);
        if (null !== $structured) {
            return new GenerationFailureReport(
                [new GenerationFailureFinding($structured->slotName ?? ($findings[0]->slotName ?? null), $structured->message)],
                $cleanedLog,
            );
        }

        if ([] === $findings) {
            $last = self::lastExceptionLine($lines);
            if (null !== $last) {
                $findings[] = new GenerationFailureFinding(null, $last);
            }
        }

        $findings = array_map(
            static fn (GenerationFailureFinding $finding): GenerationFailureFinding => new GenerationFailureFinding(
                $finding->slotName,
                self::formatMessage($finding->message),
            ),
            $findings,
        );

        return new GenerationFailureReport(self::dedupe($findings), $cleanedLog);
    }

    /**
     * One-line summary suitable for a badge: the best finding's message, or the last
     * meaningful line of the cleaned log. Never returns the raw multi-kilobyte blob.
     */
    public static function summarize(?string $reason): string
    {
        $report = self::parse($reason);
        if ([] !== $report->findings) {
            return $report->findings[0]->message;
        }

        $lines = array_values(array_filter(
            preg_split('/\r?\n/', $report->cleanedLog) ?: [],
            static fn (string $line): bool => '' !== trim($line),
        ));
        if ([] === $lines) {
            return '';
        }

        return self::formatMessage(trim($lines[count($lines) - 1]));
    }

    /**
     * Story 44.1: the file the world asked for when the generation failed on it, else null. Read from the
     * generator's record only: older images opened a file dialog and failed for an unrelated reason.
     */
    public static function requiredFile(?string $reason): ?RequiredGenerationFile
    {
        $record = self::failureRecord(trim($reason ?? ''));
        $required = $record['requiredFile'] ?? null;

        return is_array($required) ? RequiredGenerationFile::fromRecord($required) : null;
    }

    /**
     * @return array<mixed>|null
     */
    private static function failureRecord(string $text): ?array
    {
        $record = null;
        foreach (preg_split('/\r?\n/', $text) ?: [] as $line) {
            $line = trim($line);
            if (!str_starts_with($line, self::FAILURE_SENTINEL)) {
                continue;
            }
            $decoded = json_decode(substr($line, \strlen(self::FAILURE_SENTINEL)), true);
            if (is_array($decoded)) {
                // Keep the last record: a retry would append a newer one.
                $record = $decoded;
            }
        }

        return $record;
    }

    private static function structuredFinding(string $text): ?GenerationFailureFinding
    {
        $record = self::failureRecord($text);
        if (null === $record) {
            return null;
        }

        $slot = is_string($record['slot'] ?? null) && '' !== $record['slot'] ? $record['slot'] : null;

        // Story 44.1: a missing file says which one, in words, rather than the raw FileNotFoundError.
        $required = is_array($record['requiredFile'] ?? null) ? RequiredGenerationFile::fromRecord($record['requiredFile']) : null;
        if (null !== $required) {
            return new GenerationFailureFinding($slot, $required->message());
        }

        $message = is_string($record['message'] ?? null) ? trim($record['message']) : '';
        if ('' === $message) {
            return null;
        }

        $type = is_string($record['type'] ?? null) ? trim($record['type']) : '';
        $detail = self::formatMessage('' !== $type ? $type.': '.$message : $message);

        // Story 33.36: Fill.py raises outside any world, so the record names no slot. When every item left
        // over and every location left empty belong to one slot, that slot's own options are what failed.
        if (null === $slot && 'FillError' === $type) {
            $fillSlot = self::singleFillErrorSlot($text, $message);
            if (null !== $fillSlot) {
                return new GenerationFailureFinding($fillSlot, self::fillErrorPlayerMessage($message, $detail));
            }
        }

        return new GenerationFailureFinding($slot, $detail);
    }

    /**
     * The one slot a Fill.py failure comes from, or null when it cannot be told for sure. Archipelago
     * prints an empty location as `Name (slot name)` and an unplaced item, which has no location, as
     * `Name (Player N)`: every location must name the same slot, and every item the same player number.
     *
     * Only a complete list proves it: the record's message is cut at 1200 characters, so a big failure loses the
     * tail of its locations there, where another slot may hide. The traceback above the record carries the
     * message whole; either one counts only when its location list runs up to the "Already placed" section
     * Fill.py prints after it.
     */
    private static function singleFillErrorSlot(string $text, string $message): ?string
    {
        $sentinelAt = strrpos($text, self::FAILURE_SENTINEL);
        $traceback = false === $sentinelAt ? '' : substr($text, 0, $sentinelAt);

        foreach ([$traceback, $message] as $source) {
            $lists = self::completeFillLists($source);
            if (null !== $lists) {
                return self::fillListsSlot(...$lists);
            }
        }

        return null;
    }

    /**
     * The unplaced items and the unfilled locations of the last Fill.py failure message of the text, or null when
     * its location list does not end on the "Already placed" section (a cut message).
     *
     * @return array{string, string}|null
     */
    private static function completeFillLists(string $source): ?array
    {
        $itemsAt = strrpos($source, 'Unplaced items:');
        if (false === $itemsAt) {
            return null;
        }
        $locationsAt = strpos($source, 'Unfilled locations:', $itemsAt);
        if (false === $locationsAt) {
            return null;
        }
        $placedAt = strpos($source, 'Already placed', $locationsAt);
        if (false === $placedAt) {
            return null;
        }

        $itemsStart = $itemsAt + \strlen('Unplaced items:');
        $locationsStart = $locationsAt + \strlen('Unfilled locations:');

        return [
            substr($source, $itemsStart, $locationsAt - $itemsStart),
            substr($source, $locationsStart, $placedAt - $locationsStart),
        ];
    }

    private static function fillListsSlot(string $items, string $locations): ?string
    {
        $slots = self::trailingParentheses($locations);
        $players = self::trailingParentheses($items);
        if (1 !== count($slots) || 1 !== count($players) || 1 !== preg_match('/^Player \d+$/', $players[0])) {
            return null;
        }

        return $slots[0];
    }

    /**
     * The distinct last parenthesis of each complete entry of a `, `-separated list. An entry cut
     * without its closing parenthesis (a truncated message) is skipped; a location name keeps its own
     * parentheses, only the last group counts.
     *
     * @return list<string>
     */
    private static function trailingParentheses(string $list): array
    {
        preg_match_all('/\(([^()]+)\)(?=, |\s*$)/u', trim($list), $matches);

        return array_values(array_unique(array_map(trim(...), $matches[1])));
    }

    private static function fillErrorPlayerMessage(string $message, string $detail): string
    {
        $count = 1 === preg_match('/No more spots to place (\d+) items?/', $message, $matches) ? (int) $matches[1] : null;
        $missing = match (true) {
            null === $count => 'certains objets n\'ont pas trouvé d\'emplacement',
            1 === $count => '1 objet n\'a pas trouvé d\'emplacement',
            default => sprintf('%d objets n\'ont pas trouvé d\'emplacement', $count),
        };
        $sentence = sprintf(
            'Les options de ce slot ne laissent pas assez de place à ses propres objets : %s. Réduis les objets ajoutés ou ouvre plus d\'emplacements dans ton YAML.',
            $missing,
        );

        return self::formatMessage($sentence.' Détail : '.$detail);
    }

    /**
     * Display shaping: a fill/accessibility error carries every (location, item) pair, which
     * is unreadable in a badge panel. Long bracketed lists collapse to their size, then the
     * whole message is bounded - the head is what carries the meaning.
     */
    private static function formatMessage(string $message): string
    {
        $collapsed = preg_replace_callback(
            '/\[[^\[\]]{120,}(\]|…)/u',
            static function (array $matches): string {
                if (']' !== $matches[1]) {
                    // Already cut upstream: no closing bracket, so no trustworthy count.
                    return '[… liste tronquée …]';
                }
                $tupleSeparators = substr_count($matches[0], '), (');
                $entries = $tupleSeparators > 0 ? $tupleSeparators + 1 : substr_count($matches[0], ',') + 1;

                return sprintf('[… %d entrées …]', $entries);
            },
            $message,
        ) ?? $message;

        return mb_strlen($collapsed) > self::MAX_MESSAGE_LENGTH
            ? mb_substr($collapsed, 0, self::MAX_MESSAGE_LENGTH).'…'
            : $collapsed;
    }

    /**
     * @return list<string>
     */
    private static function stripNoise(string $text): array
    {
        $kept = [];
        $inPipBlock = false;

        foreach (preg_split('/\r?\n/', $text) ?: [] as $line) {
            $line = rtrim($line);

            if (str_starts_with($line, 'Warning: pip install failed for ')) {
                $inPipBlock = true;
                continue;
            }
            // pip's own output lines are "ERROR: " (with a space) - distinct from the
            // meaningful "ERROR:root:" logger lines, which must survive.
            if ($inPipBlock && str_starts_with($line, 'ERROR: ')) {
                continue;
            }
            $inPipBlock = false;

            if (str_starts_with($line, 'DEBUG ')) {
                continue;
            }
            // The machine-readable record is for the parser, not for the human panel.
            if (str_starts_with($line, self::FAILURE_SENTINEL)) {
                continue;
            }

            $kept[] = $line;
        }

        return $kept;
    }

    /**
     * @param list<string> $lines
     *
     * @return list<GenerationFailureFinding>
     */
    private static function playerMarkerFindings(array $lines): array
    {
        $findings = [];
        $lastException = null;

        foreach ($lines as $index => $line) {
            if (1 === preg_match(self::PLAYER_MARKER_PATTERN, $line, $matches)) {
                $findings[] = new GenerationFailureFinding($matches[1], $lastException ?? $line);
                continue;
            }
            $message = self::exceptionMessageAt($lines, $index);
            if (null !== $message) {
                $lastException = $message;
            }
        }

        return $findings;
    }

    /**
     * Message of the exception whose header sits at $index, or null when that line is not a
     * header. A header with an inline message is returned as-is; a header with an empty
     * message (`OptionError:` - the world raised a multi-line, often decorated, block) is
     * completed with the following unindented lines, which is where the actionable text is.
     *
     * @param list<string> $lines
     */
    private static function exceptionMessageAt(array $lines, int $index): ?string
    {
        if (1 !== preg_match(self::EXCEPTION_HEADER_PATTERN, $lines[$index], $matches)) {
            return null;
        }

        $type = $matches[1];
        $inline = trim($matches[2]);
        if ('' !== $inline) {
            return $lines[$index];
        }

        $continuation = [];
        for ($ahead = $index + 1; $ahead < count($lines); ++$ahead) {
            $next = $lines[$ahead];

            if ('' === trim($next)) {
                // Blank lines before the message are part of the world's formatting; a blank
                // line after it means the message is over.
                if ([] === $continuation) {
                    continue;
                }
                break;
            }
            // A traceback frame, the AutoWorld marker, a numbered player-file entry or another
            // exception header all mean we left the message body.
            if ($next !== ltrim($next)
                || str_starts_with($next, 'Traceback')
                || 1 === preg_match(self::PLAYER_MARKER_PATTERN, $next)
                || 1 === preg_match(self::PLAYER_FILE_PATTERN, $next)
                || 1 === preg_match(self::EXCEPTION_HEADER_PATTERN, $next)) {
                break;
            }

            $continuation[] = trim($next);
            if (count($continuation) >= self::MAX_CONTINUATION_LINES) {
                break;
            }
        }

        if ([] === $continuation) {
            return null;
        }

        return mb_substr($type.': '.implode(' ', $continuation), 0, self::MAX_MESSAGE_LENGTH);
    }

    /**
     * @param list<string> $lines
     *
     * @return list<GenerationFailureFinding>
     */
    private static function playerFileFindings(array $lines): array
    {
        $findings = [];

        foreach ($lines as $index => $line) {
            if (1 !== preg_match(self::PLAYER_FILE_PATTERN, $line, $matches)) {
                continue;
            }

            // The generator prints the exception right under the numbered "File ... is invalid"
            // entry; scan a few lines ahead, stopping at the next numbered entry.
            $message = 'Fichier YAML invalide.';
            for ($ahead = $index + 1; $ahead < min($index + 6, count($lines)); ++$ahead) {
                if (1 === preg_match('/^\d+\. File /', $lines[$ahead])) {
                    break;
                }
                if (1 === preg_match(self::EXCEPTION_LINE_PATTERN, $lines[$ahead])) {
                    $message = $lines[$ahead];
                    break;
                }
            }

            $findings[] = new GenerationFailureFinding($matches[1], $message);
        }

        return $findings;
    }

    /**
     * @param list<string> $lines
     */
    private static function lastExceptionLine(array $lines): ?string
    {
        $last = null;
        foreach (array_keys($lines) as $index) {
            $message = self::exceptionMessageAt($lines, $index);
            if (null !== $message) {
                $last = $message;
            }
        }

        return $last;
    }

    /**
     * @param list<GenerationFailureFinding> $findings
     *
     * @return list<GenerationFailureFinding>
     */
    private static function dedupe(array $findings): array
    {
        $seen = [];
        $unique = [];
        foreach ($findings as $finding) {
            $key = ($finding->slotName ?? "\0").'|'.$finding->message;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $unique[] = $finding;
        }

        return $unique;
    }
}
