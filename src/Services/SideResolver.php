<?php

namespace Kindaw\Modboard\Services;

use Kindaw\Modboard\Models\Mod;

/**
 * Decides where a mod runs: server, both or client.
 *
 * A side guess is ['side' => server|both|client, 'conf' => high|medium|low, 'ev' => why].
 */
class SideResolver
{
    public const SIDES = ['server', 'both', 'client'];

    private const CONF_RANK = ['high' => 3, 'medium' => 2, 'low' => 1, 'none' => 0];

    /**
     * Strongest wins: your override > higher confidence (the jar wins ties) > "both".
     *
     * @return array{0: string, 1: bool, 2: string} [side, conflict, by] where by is you|jar|provider|default
     */
    public static function resolve(?array $provider, ?array $jar, ?string $override): array
    {
        $jar = in_array($jar['side'] ?? null, self::SIDES, true) ? $jar : null;
        $provider = in_array($provider['side'] ?? null, self::SIDES, true) ? $provider : null;
        $conflict = $jar !== null && $provider !== null && $jar['side'] !== $provider['side']
            && self::rank($jar) >= 2;
        if (in_array($override, self::SIDES, true)) {
            return [$override, false, 'you'];
        }
        if ($jar === null && $provider === null) {
            return ['both', false, 'default'];
        }
        if ($jar === null) {
            return [$provider['side'], false, 'provider'];
        }
        if ($provider === null || self::rank($jar) >= self::rank($provider)) {
            return [$jar['side'], $conflict, 'jar'];
        }

        return [$provider['side'], $conflict, 'provider'];
    }

    /**
     * Sides for a whole list. A required dependency must be wherever the mods that need it are:
     * if a "both" mod needs a library the jar calls server-only, the library becomes "both".
     * Your own choice (override) is never changed. Disabled mods don't pull their deps.
     *
     * @param  array<string, array{provider?: ?array, jar?: ?array, override?: ?string, deps?: ?array, disabled?: bool}>  $mods  by key
     * @return array<string, array{0: string, 1: bool, 2: string}>
     */
    public static function effective(array $mods): array
    {
        $res = [];
        foreach ($mods as $k => $m) {
            $res[$k] = self::resolve($m['provider'] ?? null, $m['jar'] ?? null, $m['override'] ?? null);
        }
        do {
            $changed = false;
            foreach ($mods as $k => $m) {
                if (! empty($m['disabled'])) {
                    continue;
                }
                foreach ($m['deps'] ?? [] as $d) {
                    if (! isset($mods[$d]) || in_array($mods[$d]['override'] ?? null, self::SIDES, true)) {
                        continue;
                    }
                    $new = $res[$d][0] === $res[$k][0] ? $res[$d][0] : 'both';
                    if ($new !== $res[$d][0]) {
                        $res[$d][0] = $new;
                        $res[$d][2] = 'dependency';
                        $changed = true;
                    }
                }
            }
        } while ($changed);

        return $res;
    }

    /**
     * @param  iterable<Mod>  $mods
     * @return array<string, array{0: string, 1: bool, 2: string}>
     */
    public static function forMods(iterable $mods): array
    {
        $in = [];
        foreach ($mods as $m) {
            $in[$m->key] = [
                'provider' => $m->side_provider, 'jar' => $m->side_jar, 'override' => $m->side_override,
                'deps' => $m->deps ?? [], 'disabled' => (bool) $m->disabled,
            ];
        }

        return self::effective($in);
    }

    private static function rank(array $guess): int
    {
        return self::CONF_RANK[$guess['conf'] ?? 'none'] ?? 0;
    }
}
