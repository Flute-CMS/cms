<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Restrictions;

use DateTimeImmutable;
use Flute\Core\Database\Entities\WriteRestriction;
use Flute\Core\Moderation\ReasonPresets;
use Flute\Core\Moderation\Values\ReasonPreset;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Support\ElapsedTime;
use Flute\Core\Surfaces\Values\Field;

/**
 * The one form that restricts a user, wherever it is opened from: where, for how long, why.
 * Reasons come from {@see ReasonPresets}; without any the moderator types one.
 */
final class RestrictionForm
{
    private const TERMS = ['1h' => 3600, '1d' => 86400, '7d' => 604800, '30d' => 2592000, 'forever' => null];

    private const BY_REASON = 'preset';
    private const OWN_REASON = 'other';

    public function __construct(
        private readonly ReasonPresets $presets,
        private readonly WriteRestrictions $restrictions,
    ) {
    }

    /**
     * @param string $scope the scope of the calling place, preselected
     * @return list<Field>
     */
    public function fields(string $scope = WriteRestriction::ANY_SCOPE): array
    {
        $presets = $this->presets->for($scope);
        $scopes =
            [$scope => $this->restrictions->scopeLabel($scope)] + array_map(__(...), $this->restrictions->scopes());
        $terms = [];
        foreach (array_keys(self::TERMS) as $term) {
            $terms[$term] = 'moderation.form.terms.' . $term;
        }
        if (array_filter(array_column($presets, 'seconds')) !== []) {
            $terms = [self::BY_REASON => 'moderation.form.terms.preset'] + $terms;
        }

        $fields = [];
        if (count($scopes) > 1) {
            $fields[] = new Field('scope', 'moderation.form.scope', Field::SELECT, true, $scope, $scopes);
        }
        $fields[] = new Field('term', 'moderation.form.term', Field::SEGMENT, true, array_key_first($terms), $terms);
        if ($presets !== []) {
            $options = [];
            foreach ($presets as $index => $preset) {
                $options['p' . $index] = $preset->label;
            }
            $fields[] = new Field(
                'preset',
                'moderation.form.reason',
                Field::SELECT,
                true,
                'p0',
                $options + [self::OWN_REASON => __('moderation.form.own_reason')],
            );
        }
        $fields[] = new Field(
            'reason',
            $presets === [] ? 'moderation.form.reason' : 'moderation.form.reason_text',
            Field::TEXTAREA,
            true,
            max: WriteRestrictions::MAX_REASON,
            description: 'moderation.form.reason_hint',
            showIf: $presets === [] ? [] : ['preset' => self::OWN_REASON],
        );

        return $fields;
    }

    /**
     * What the posted form asks for. Call after the fields were validated.
     *
     * @param array<string, mixed> $input
     * @return array{scope: string, until: ?DateTimeImmutable, reason: string, url: ?string, error: ?string}
     *     `error` names the field the form cannot be read at: `term`
     */
    public function read(array $input, string $scope = WriteRestriction::ANY_SCOPE): array
    {
        [$values] = Field::check($this->fields($scope), $input);
        $preset = null;
        $key = (string) ( $values['preset'] ?? '' );
        if (str_starts_with($key, 'p')) {
            $preset = $this->presets->for($scope)[(int) substr($key, 1)] ?? null;
        }

        $term = (string) ( $values['term'] ?? '' );
        $seconds = $term === self::BY_REASON ? $preset?->seconds : self::TERMS[$term] ?? null;
        $forever = $term === 'forever';

        return [
            'scope' => (string) ( $values['scope'] ?? $scope ),
            'until' => $seconds === null ? null : ElapsedTime::shift(new DateTimeImmutable(), $seconds),
            'reason' => $preset instanceof ReasonPreset ? $preset->reason : (string) ( $values['reason'] ?? '' ),
            'url' => $preset?->url,
            'error' => $seconds === null && !$forever ? 'term' : null,
        ];
    }
}
