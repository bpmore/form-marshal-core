<?php

declare(strict_types=1);

use Bpmore\FormMarshalCore\Detection\Classifier;
use Bpmore\FormMarshalCore\Detection\FieldAnalyzer;
use Bpmore\FormMarshalCore\Detection\FormContext;
use Bpmore\FormMarshalCore\Detection\Lexicon;
use Bpmore\FormMarshalCore\Detection\Patterns\PatternSet;
use Bpmore\FormMarshalCore\Detection\SampleResult;
use Bpmore\FormMarshalCore\Detection\ValueScanner;
use Bpmore\FormMarshalCore\Vendor\Symfony\Component\Yaml\Yaml;

beforeEach(function () {
    $this->scanner = new ValueScanner(PatternSet::default(), new FieldAnalyzer(Lexicon::default()));
});

it('validates structured numbers in an ordinary text field', function (string $fixture, string $detector) {
    $cases = Yaml::parseFile(__DIR__ . '/Fixtures/values/' . $fixture);
    foreach (['matches' => true, 'misses' => false] as $group => $expected) {
        foreach ($cases[$group] as $index => $value) {
            $hits = $this->scanner->count_hits([[1 => $value]], [1 => 'text']);
            $this->assertSame($expected, isset($hits[1][$detector]), "$group case $index");
        }
    }
})->with([
    'social security number' => ['ssn.yaml', 'ssn'],
    'card number' => ['cards.yaml', 'card'],
]);

it('counts each detector once per entry and field, including subinputs', function () {
    $ssn = '123-45-6789';
    $entries = [
        ['2.1' => $ssn, '2.2' => $ssn, 'entry_id' => $ssn, '3' => [$ssn], 8 => $ssn],
        [2 => $ssn, 3 => null, 8 => ''],
    ];
    $hits = $this->scanner->count_hits($entries, [2 => 'text', 3 => 'text']);
    expect($hits)->toBe([2 => ['ssn' => 2]]);
});

it('bounds long fields without losing a signal before a split UTF-8 character', function () {
    $padding = str_repeat('x ', ValueScanner::MAX_VALUE_BYTES);
    $ssn = '123-45-6789';
    $words = 'diagnosis ';
    $split = $words . str_repeat('x', ValueScanner::MAX_VALUE_BYTES - strlen($words) - 1) . "é";
    $hits = $this->scanner->count_hits(
        [[1 => $ssn . ' ' . $padding, 2 => $padding . $ssn, 3 => $split]],
        [1 => 'text', 2 => 'text', 3 => 'textarea']
    );
    expect($hits)->toBe([1 => ['ssn' => 1], 3 => ['health_terms' => 1]]);
});

it('carries only metadata from submitted values through the final finding', function () {
    $form = ['id' => 1, 'title' => 'Contact', 'fields' => [
        ['id' => 1, 'type' => 'text', 'label' => 'Message'],
    ]];
    $text = 'Example marker loremipsumxyz 123-45-6789';
    $hits = $this->scanner->count_hits([[1 => $text]], [1 => 'text']);
    $sample = new SampleResult(1, $hits);
    $context = (new FormContext())->with_sample($sample);
    $finding = (new Classifier(Lexicon::default()))->classify($form, $context);
    expect($finding->get_field_identifier_tags(1))->toHaveKey('ssn');
    $output = serialize([$sample, $finding, serializeFinding($finding->to_summary(), $finding->get_signals())]);
    foreach (['loremipsumxyz', '123-45-6789', '6789'] as $fragment) {
        $this->assertFalse(strpos($output, $fragment) !== false, 'A synthetic value survived the scan.');
    }
});
