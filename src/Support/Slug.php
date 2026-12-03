<?php

namespace Kindaw\Modboard\Support;

class Slug
{
    /** Lower-case a-z0-9 words joined by "-", at most 60 chars; "mod" when nothing is left. */
    public static function slugify(string $s): string
    {
        $s = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($s)), '-');

        return substr($s, 0, 60) ?: 'mod';
    }

    /** A slug not in $taken: base, base-2, base-3, … */
    public static function unique(string $name, array $taken): string
    {
        $base = substr(self::slugify($name), 0, 36) ?: 'x';
        $taken = array_flip($taken);
        $cand = $base;
        for ($i = 2; isset($taken[$cand]); $i++) {
            $cand = $base.'-'.$i;
        }

        return $cand;
    }

    /** Letters and digits only, for "is this the same mod under another name" checks. */
    public static function norm(?string $s): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', strtolower((string) $s));
    }
}
