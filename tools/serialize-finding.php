<?php

declare(strict_types=1);

/** Serialize either engine's full result without giving either engine control over the comparison. */
function serializeFinding(array $summary, array $signals): string
{
    $rows = array_map(static function ($signal): array {
        return $signal->to_array();
    }, $signals);
    usort($rows, static function (array $left, array $right): int {
        return strcmp(json_encode($left, JSON_THROW_ON_ERROR), json_encode($right, JSON_THROW_ON_ERROR));
    });

    return json_encode(
        ['summary' => $summary, 'signals' => $rows],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    ) . "\n";
}
