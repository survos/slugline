<?php

declare(strict_types=1);

namespace Survos\Slugline;

/**
 * Checks a script's notes against a vocabulary and, when given, the project's asset catalog: unknown keys,
 * directives and declaration kinds, invalid values and media fragments, duplicate IDs, and references to
 * keys nothing defines.
 *
 * Without a catalog, references follow the vocabulary's `refs` policy per kind:
 * - required: must be declared in the script (`cite=` → `def src:`, `mus=` → `def mus:`);
 * - declared-or-manifest: checked when the script declares that kind or the caller passes known IDs
 *   (`img=`: rph maps IDs in a media manifest);
 * - external: checked only against IDs the caller passes (`voice=`).
 * With a catalog, every reference must resolve to the catalog or an inline `def`; the catalog wins.
 * A title page with `Citations: required` also warns on narration that no citation covers (References::uncited).
 */
final class Linter
{
    private readonly Vocabulary $vocabulary;

    public function __construct(?Vocabulary $vocabulary = null)
    {
        $this->vocabulary = $vocabulary ?? Vocabulary::bundled();
    }

    /**
     * @param array<string, list<string>> $known IDs known outside the script, by kind: ['voice' => [...], 'img' => [...]]
     *
     * @return list<Problem>
     */
    public function lint(Script $script, array $known = [], ?Catalog $catalog = null): array
    {
        return $this->check($script, $known, $catalog)[0];
    }

    /**
     * @param array<string, list<string>> $known
     *
     * @return list<Problem> errors only
     */
    public function errors(Script $script, array $known = [], ?Catalog $catalog = null): array
    {
        return array_values(array_filter($this->lint($script, $known, $catalog), static fn (Problem $p): bool => Problem::ERROR === $p->severity));
    }

    /**
     * Lints every script of a project against its catalog, then the catalog itself: entries of an unknown
     * kind, characters whose portrait or voice is missing, and entries no script uses.
     *
     * @param array<string, Script> $scripts by name (file path)
     *
     * @return array<string, list<Problem>> problems by script name; the catalog's under its path or 'catalog'
     */
    public function lintProject(Catalog $catalog, array $scripts): array
    {
        $results = [];
        $used = ['asset' => [], 'character' => [], 'source' => []];
        foreach ($scripts as $name => $script) {
            [$problems, $uses] = $this->check($script, [], $catalog);
            $results[$name] = $problems;
            foreach ($uses as $group => $keys) {
                $used[$group] += $keys;
            }
        }
        // A character in use brings its portrait and voice with it.
        foreach (array_keys($used['character']) as $cue) {
            foreach (['portrait', 'voice'] as $field) {
                if (isset($catalog->characters[$cue][$field])) {
                    $used['asset'][MediaRef::parse((string) $catalog->characters[$cue][$field])->key] = true;
                }
            }
        }

        $problems = [];
        foreach ($catalog->assets as $key => $asset) {
            $kind = $asset['kind'] ?? null;
            if (!\in_array($kind, Catalog::KINDS, true)) {
                $problems[] = new Problem(sprintf('Asset %s has kind "%s"; use one of %s.', $key, $kind ?? '', implode(', ', Catalog::KINDS)));
            }
            if ('voice' === $kind && !isset($asset['draft']) && !isset($asset['final'])) {
                $problems[] = new Problem(sprintf('Voice %s needs a draft preset or a final voice.', $key));
            }
            if ('voice' !== $kind && !isset($asset['source']) && !isset($asset['actions'])) {
                $problems[] = new Problem(sprintf('Asset %s has no source.', $key), severity: Problem::WARNING);
            }
        }
        foreach ($catalog->characters as $cue => $character) {
            foreach (['portrait' => ['image', 'page'], 'voice' => ['voice']] as $field => $kinds) {
                if (!isset($character[$field])) {
                    continue;
                }
                $value = (string) $character[$field];
                if (!MediaRef::check($value, $message)) {
                    $problems[] = new Problem(sprintf('Character %s: %s', $cue, $message));
                } elseif (!\in_array($catalog->asset($value)['kind'] ?? null, $kinds, true)) {
                    $problems[] = new Problem(sprintf('Character %s has %s=%s, which is not a cataloged %s.', $cue, $field, $value, implode(' or ', $kinds)));
                }
            }
        }
        foreach (['asset' => $catalog->assets, 'character' => $catalog->characters, 'source' => $catalog->sources] as $group => $entries) {
            foreach (array_keys($entries) as $key) {
                if (!isset($used[$group][$key])) {
                    $problems[] = new Problem(sprintf('Catalog %s %s is not used by any script.', $group, $key), severity: Problem::WARNING);
                }
            }
        }
        $results[$catalog->path ?? 'catalog'] = [...$catalog->problems, ...$problems];

        return $results;
    }

    /**
     * @param array<string, list<string>> $known
     *
     * @return array{list<Problem>, array{asset: array<string, true>, character: array<string, true>, source: array<string, true>}}
     */
    private function check(Script $script, array $known, ?Catalog $catalog): array
    {
        $problems = [];
        foreach ($script->vocabularies() as $id) {
            if (!$this->vocabulary->accepts($id)) {
                $problems[] = new Problem(sprintf('Vocabulary "%s" is not %s; its keys are checked against %s.', $id, $this->vocabulary->id(), $this->vocabulary->id()), severity: Problem::WARNING);
            }
        }

        $declared = [];
        $references = [];
        foreach ($script->notes as $i => $note) {
            $this->note($note, 'script', $script->noteLines[$i] ?? null, $problems, $declared, $references, $catalog);
        }
        $ids = [];
        foreach ($script->scenes as $scene) {
            foreach ($scene->notes as $note) {
                $this->note($note, 'scene', $scene->line, $problems, $declared, $references, $catalog);
            }
            foreach ($scene->elements as $element) {
                foreach ($element->notes as $note) {
                    $this->note($note, 'element', $element->line, $problems, $declared, $references, $catalog);
                }
                if (null !== $id = $element->id()) {
                    if (isset($ids[$id])) {
                        $problems[] = new Problem(sprintf('Duplicate id "%s" (first on line %s).', $id, $ids[$id] ?? '?'), $element->line);
                    }
                    $ids[$id] ??= $element->line;
                }
            }
        }

        $used = ['asset' => [], 'character' => [], 'source' => []];
        foreach ($references as [$kind, $value, $line, $key]) {
            $ref = MediaRef::parse($value);
            if (null !== $catalog) {
                $group = $this->group($kind);
                $entry = $this->catalogEntry($catalog, $kind, $ref->key);
                if (null !== $entry) {
                    $used[$group][$ref->key] = true;
                    continue;
                }
                if (isset($declared[$kind][$ref->key])) {
                    continue;
                }
                $problems[] = new Problem(sprintf('%s=%s refers to %s, which is not in the catalog%s or declared with [[def %s:%s ...]].', $key, $value, $ref->key, null === $catalog->path ? '' : ' ('.basename($catalog->path).')', $kind, $ref->key), $line);
                continue;
            }
            if (!$this->resolves($kind, $ref->key, $declared, $known)) {
                $problems[] = new Problem(sprintf('%s=%s refers to %s:%s, which is not declared with [[def %s:%s ...]].', $key, $value, $kind, $ref->key, $kind, $ref->key), $line);
            }
        }

        if (self::citationsRequired($script)) {
            foreach ($script->elements() as $element) {
                if (ElementType::Dialogue !== $element->type || $element->annotation()->has('attribution')) {
                    continue;
                }
                if (null !== $rest = References::uncited($element)) {
                    $problems[] = new Problem(sprintf('No citation covers "%s"; cite it inline ([[cite=...]]) after the sentence it rests on.', mb_strimwidth($rest, 0, 70, '…')), $element->line, Problem::WARNING);
                }
            }
        }

        $characters = $declared['char'] ?? [];
        if (null !== $catalog) {
            $characters += array_fill_keys(array_keys($catalog->characters), true);
        }
        $seen = [];
        foreach ($script->elements() as $element) {
            $speaker = $element->speaker;
            if (null === $speaker || 'XXX' === $speaker || isset($seen[$speaker])) {
                continue;
            }
            $seen[$speaker] = true;
            $id = Script::cueId($speaker);
            if (isset($catalog?->characters[$speaker])) {
                $used['character'][$speaker] = true;
            } elseif (isset($catalog?->characters[$id])) {
                $used['character'][$id] = true;
            } elseif ([] !== $characters && !isset($characters[$speaker]) && !isset($characters[$id])) {
                $problems[] = new Problem(sprintf('Speaker %s has no [[def char:%s ...]]%s.', $speaker, $id, null === $catalog ? '' : ' or catalog character'), $element->line, Problem::WARNING);
            }
        }

        return [$problems, $used];
    }

    /**
     * @param array<int, Problem>                             $problems
     * @param array<string, array<string, true>>              $declared
     * @param array<int, array{string, string, ?int, string}> $references
     */
    private function note(string $note, string $scope, ?int $line, array &$problems, array &$declared, array &$references, ?Catalog $catalog): void
    {
        $annotation = Annotation::parse($note);
        $where = ' In [['.$note.']].';
        foreach ($annotation->stray as $token) {
            $problems[] = new Problem(sprintf('Unexpected "%s"; attributes are key=value and free text is quoted.%s', $token, $where), $line);
        }

        if (null !== $annotation->directive) {
            if (!\in_array($annotation->directive, $this->vocabulary->directives(), true)) {
                $problems[] = new Problem(sprintf('Unknown directive "%s".%s', $annotation->directive, $where), $line);

                return;
            }
            $this->declaration($annotation, $scope, $line, $where, $problems, $declared, $references, $catalog);

            return;
        }

        foreach ($annotation->attributes as $key => $value) {
            $rule = $this->vocabulary->key($key);
            if (null === $rule) {
                $problems[] = new Problem(sprintf('Unknown key "%s".%s', $key, $where), $line);
                continue;
            }
            if (isset($rule['scope']) && !\in_array($scope, $rule['scope'], true)) {
                $problems[] = new Problem(sprintf('%s= belongs on a %s, not on the %s.%s', $key, implode(' or ', $rule['scope']), $scope, $where), $line);
            }
            $this->value($key, $value, $rule, $line, $where, $problems, $references);
        }
    }

    /**
     * @param array<int, Problem>                             $problems
     * @param array<string, array<string, true>>              $declared
     * @param array<int, array{string, string, ?int, string}> $references
     */
    private function declaration(Annotation $def, string $scope, ?int $line, string $where, array &$problems, array &$declared, array &$references, ?Catalog $catalog): void
    {
        $rule = null === $def->kind ? null : $this->vocabulary->def($def->kind);
        if (null === $rule || null === $def->id) {
            $problems[] = new Problem(sprintf('Unknown declaration "%s".%s', $def->subject() ?? '', $where), $line);

            return;
        }
        if ('script' !== $scope) {
            $problems[] = new Problem(sprintf('Declare %s on its own line.%s', $def->subject(), $where), $line, Problem::WARNING);
        }
        if (isset($declared[$def->kind][$def->id])) {
            $problems[] = new Problem(sprintf('%s is declared twice.', $def->subject()), $line);
        }
        $declared[$def->kind][$def->id] = true;
        if (null !== $catalog && null !== $this->catalogEntry($catalog, $def->kind, $def->id)) {
            $problems[] = new Problem(sprintf('%s is also in the catalog, which wins; remove the inline def.', $def->subject()), $line, Problem::WARNING);
        }
        if ('required' === ($rule['text'] ?? null) && null === $def->text) {
            $problems[] = new Problem(sprintf('%s needs quoted text.%s', $def->subject(), $where), $line);
        }
        foreach ($rule['requires'] ?? [] as $key) {
            if (!$def->has($key)) {
                $problems[] = new Problem(sprintf('%s needs %s=.%s', $def->subject(), $key, $where), $line);
            }
        }
        foreach ($def->attributes as $key => $value) {
            $keyRule = $rule['keys'][$key] ?? null;
            if (null === $keyRule) {
                $problems[] = new Problem(sprintf('Unknown key "%s" for def %s.%s', $key, $def->kind, $where), $line);
                continue;
            }
            $this->value($key, $value, $keyRule, $line, $where, $problems, $references);
        }
    }

    /**
     * @param array<string, mixed>                            $rule
     * @param array<int, Problem>                             $problems
     * @param array<int, array{string, string, ?int, string}> $references
     */
    private function value(string $key, string $value, array $rule, ?int $line, string $where, array &$problems, array &$references): void
    {
        $type = $rule['type'] ?? null;
        if ('audio' === $key && 1 === preg_match('~^(https?://|/)~', $value)) {
            $problems[] = new Problem(sprintf('audio=%s is a file; generated narration is not cataloged, and a line\'s recording is found by its line ID at build time.%s', $value, $where), $line, Problem::WARNING);

            return;
        }
        if (!$this->vocabulary->valid($rule, $value)) {
            $problems[] = new Problem(sprintf('Invalid %s "%s".%s', $key, $value, $where), $line);

            return;
        }
        if (isset($rule['deprecated'])) {
            $problems[] = new Problem(sprintf('%s= is deprecated: %s%s', $key, $rule['deprecated'], $where), $line, Problem::WARNING);
        }
        $refs = match (true) {
            'ref' === $type => array_map(static fn (string $id): array => [(string) $rule['kind'], $id], ($rule['list'] ?? false) ? Annotation::split($value) : [$value]),
            'image' === $type && 1 !== preg_match('~^(https?://|/)~', $value) => [['img', $value]],
            'music' === $type => array_map(static fn (string $cue): array => ['mus', explode(':', $cue)[0]], Annotation::split($value)),
            'sounds' === $type => array_map(static fn (string $id): array => ['sfx', $id], Annotation::split($value)),
            'beds' === $type => array_map(static fn (string $bed): array => ['amb', explode(':', $bed)[0]], Annotation::split($value)),
            default => [],
        };
        foreach ($refs as [$kind, $id]) {
            if (!MediaRef::check($id, $message)) {
                $problems[] = new Problem(sprintf('%s=%s: %s%s', $key, $id, $message, $where), $line);
                continue;
            }
            $references[] = [$kind, $id, $line, $key];
        }
    }

    /** The title page says `Citations: required`: every narrated sentence rests on a cited source. */
    private static function citationsRequired(Script $script): bool
    {
        foreach ($script->titlePage as $key => $value) {
            if ('citations' === strtolower((string) $key)) {
                return 'required' === strtolower(trim(\is_array($value) ? implode(' ', $value) : (string) $value));
            }
        }

        return false;
    }

    /** @return 'asset'|'character'|'source' */
    private function group(string $kind): string
    {
        return match ($kind) {
            'src' => 'source',
            'char' => 'character',
            default => 'asset',
        };
    }

    /** @return array<string, mixed>|null */
    private function catalogEntry(Catalog $catalog, string $kind, string $key): ?array
    {
        return match ($kind) {
            'src' => $catalog->sources[$key] ?? null,
            'char' => $catalog->characters[$key] ?? null,
            default => \in_array($catalog->assets[$key]['kind'] ?? null, $this->vocabulary->catalogKinds($kind), true) ? $catalog->assets[$key] : null,
        };
    }

    /**
     * @param array<string, array<string, true>> $declared
     * @param array<string, list<string>>        $known
     */
    private function resolves(string $kind, string $id, array $declared, array $known): bool
    {
        if (isset($declared[$kind][$id]) || \in_array($id, $known[$kind] ?? [], true)) {
            return true;
        }

        return match ($this->vocabulary->refPolicy($kind)) {
            'required' => false,
            'declared-or-manifest' => !isset($declared[$kind]) && !isset($known[$kind]),
            default => !isset($known[$kind]),
        };
    }
}
