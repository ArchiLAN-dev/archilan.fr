<?php

declare(strict_types=1);

namespace App\Surveys\Infrastructure\Dbal;

/** Story 51.7: reads the JSON columns of a survey row. */
final readonly class SurveyJson
{
    /**
     * A JSON list of ids, as `survey.audience_event_ids` holds it; anything else reads as no id.
     *
     * @return list<string>
     */
    public static function ids(mixed $value): array
    {
        if (!is_string($value) || '' === $value) {
            return [];
        }
        try {
            $decoded = json_decode($value, true, 4, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        return is_array($decoded) ? array_values(array_filter($decoded, is_string(...))) : [];
    }
}
