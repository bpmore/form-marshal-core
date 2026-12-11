<?php

use Bpmore\FormMarshalCore\Rules\RulePackLoader;

function temporaryJsonPack(array $settings): string
{
    $path = sys_get_temp_dir() . '/form-marshal-pack-' . bin2hex(random_bytes(8)) . '.json';
    file_put_contents($path, json_encode(['version' => 1] + $settings, JSON_THROW_ON_ERROR));
    return $path;
}

it('loads the default pack with retention off', function () {
    $pack = RulePackLoader::load();
    expect($pack->settings()['retention'])->toBe(['enabled' => false, 'default_days' => null]);
    expect($pack->classifier()->classify(['fields' => []])->get_class())->toBe('clear');
});

it('loads a YAML directory and changes only the named rules', function () {
    $form = ['fields' => [['id' => 9, 'type' => 'text', 'label' => 'Chart token']]];
    $ordinary = ['fields' => [['id' => 9, 'type' => 'email', 'label' => 'Contact']]];
    $default = RulePackLoader::load();
    $pack = RulePackLoader::load(['default', __DIR__ . '/Fixtures/packs/sample-policy-pack']);
    expect($default->classifier()->classify($form)->get_class())->toBe('clear');
    expect($pack->classifier()->classify($form)->get_categories())->toContain('mrn');
    expect($default->classifier()->classify($ordinary)->get_severity())->toBe('moderate');
    expect($pack->classifier()->classify($ordinary)->get_severity())->toBe('critical');
    $entries = [['1' => 'CHT-0000001'], ['1' => 'MRN 00000001']];
    expect($pack->valueScanner()->count_hits($entries, [1 => 'text'])[1]['mrn'])->toBe(2);
    expect($default->valueScanner()->count_hits($entries, [1 => 'text'])[1]['mrn'])->toBe(1);
    expect($pack->settings()['retention'])->toBe(['enabled' => true, 'default_days' => 30]);
    expect($pack->settings()['messages']['blocked_form'])->toContain('phone');
});

it('merges terms and resolves scalar settings in file order across YAML and JSON', function () {
    $sample = __DIR__ . '/Fixtures/packs/sample-policy-pack/rules.yaml';
    $json = temporaryJsonPack([
        'lexicon' => ['identifier' => ['mrn' => ['chart token', 'intake token']]],
        'severity' => ['pii' => 'moderate'],
    ]);
    try {
        $forward = RulePackLoader::load([$sample, $json])->settings();
        $reverse = RulePackLoader::load([$json, $sample])->settings();
        expect($forward['lexicon']['identifier']['mrn'])->toBe(['chart token', 'intake token']);
        expect($forward['severity']['pii'])->toBe('moderate');
        expect($reverse['severity']['pii'])->toBe('critical');
    } finally {
        unlink($json);
    }
});

it('rejects malformed settings before creating a scanner', function (array $settings) {
    $path = temporaryJsonPack($settings);
    try {
        expect(fn () => RulePackLoader::load([$path]))->toThrow(InvalidArgumentException::class);
    } finally {
        unlink($path);
    }
})->with([
    'unknown section' => [['typo' => []]],
    'unknown key' => [['thresholds' => ['id' => 0.7]]],
    'threshold outside range' => [['thresholds' => ['identifier' => -1]]],
    'invalid severity' => [['severity' => ['pii' => 'severe']]],
    'unknown class' => [['severity' => ['clinical' => 'high']]],
    'bad expression' => [['detection' => ['mrn_patterns' => ['/[broken/']]]],
    'keyed string list' => [['lexicon' => ['health' => ['term' => 'visit']]]],
    'unkeyed identifier list' => [['lexicon' => ['identifier' => ['term']]]],
    'wrong term type' => [['lexicon' => ['allowlist' => [false]]]],
    'invalid retention' => [['retention' => ['default_days' => 0]]],
    'string retention flag' => [['retention' => ['enabled' => 'false']]],
    'empty message' => [['messages' => ['blocked_form' => ' ']]],
]);

it('requires a real local pack', function () {
    expect(fn () => RulePackLoader::load(['invalid-pack-absent']))->toThrow(InvalidArgumentException::class);
    expect(fn () => RulePackLoader::load(['https://example.org/rules.yaml']))->toThrow(InvalidArgumentException::class);
});

it('retains structured WordPress health terms and can clear an alert', function () {
    $term = ['term' => 'novelclinical', 'weight' => 0.85, 'stem' => true];
    $json = temporaryJsonPack(['lexicon' => ['health' => [$term]], 'messages' => ['cp_alert' => null]]);
    try {
        $pack = RulePackLoader::load([$json, $json]);
        expect($pack->settings()['lexicon']['health'])->toBe([$term]);
        expect($pack->settings()['messages'])->toBe(['cp_alert' => null]);
        expect($pack->classifier()->classify(['fields' => [
            ['id' => 1, 'type' => 'text', 'label' => 'Novelclinicality'],
        ]])->get_class())->toBe('phi');
    } finally {
        unlink($json);
    }
});
