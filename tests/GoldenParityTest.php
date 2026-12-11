<?php

declare(strict_types=1);

use Bpmore\FormMarshalCore\Detection\Classifier;
use Bpmore\FormMarshalCore\Detection\FormContext;
use Bpmore\FormMarshalCore\Detection\Lexicon;

it('reproduces every byte of every WordPress finding on synthetic forms', function () {
    $fixtures = dirname(__DIR__) . '/tests/Fixtures';
    $inputs = json_decode(file_get_contents($fixtures . '/forms/wordpress-inputs.json'), true, 512, JSON_THROW_ON_ERROR);
    $probes = json_decode(file_get_contents($fixtures . '/forms/wordpress-probes.json'), true, 512, JSON_THROW_ON_ERROR);
    foreach ($probes as $name => $form) {
        $inputs['probe-' . $name . '.json'] = ['form' => $form, 'context' => []];
    }

    ksort($inputs, SORT_STRING);
    $files = array_values(array_diff(scandir($fixtures . '/golden'), ['.', '..']));
    expect($files)->toHaveCount(41)->toBe(array_keys($inputs));

    $core = new Classifier(Lexicon::default());
    foreach ($inputs as $name => $input) {
        $finding = $core->classify($input['form'], new FormContext($input['context']));
        $actual = serializeFinding($finding->to_summary(), $finding->get_signals());
        $this->assertSame(file_get_contents($fixtures . '/golden/' . $name), $actual, $name);
    }
});
