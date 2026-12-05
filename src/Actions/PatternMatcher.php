<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Actions;

class PatternMatcher
{
    /**
     * Check if any pattern matches the given subject using case-insensitive substring or simple '*' glob.
     */
    public static function any(array $patterns, string $subject, bool $globMustCoverFullSubject = false): bool
    {
        foreach ($patterns as $pattern) {
            if ($pattern !== null && self::matches($pattern, $subject, $globMustCoverFullSubject)) {
                return true;
            }
        }

        return false;
    }

    private static function matches(mixed $rawPattern, string $subject, bool $globMustCoverFullSubject): bool
    {
        $pattern = is_scalar($rawPattern) ? trim((string) $rawPattern) : '';
        if ($pattern === '') {
            return false;
        }

        if (str_contains($pattern, '*')) {
            $regexBody = str_replace('\\*', '.*', preg_quote($pattern, '/'));
            $regex = $globMustCoverFullSubject ? '/^'.$regexBody.'$/i' : '/'.$regexBody.'/i';

            return @preg_match($regex, $subject) === 1;
        }

        return stripos($subject, $pattern) !== false;
    }
}
