<?php

declare(strict_types=1);

namespace Bpmore\FormMarshalCore\Rules;

use Bpmore\FormMarshalCore\Detection\Classifier;
use Bpmore\FormMarshalCore\Detection\FieldAnalyzer;
use Bpmore\FormMarshalCore\Detection\Lexicon;
use Bpmore\FormMarshalCore\Detection\Patterns\PatternSet;
use Bpmore\FormMarshalCore\Detection\ValueScanner;

final class RulePack
{
    private array $settings;

    /** @internal Use RulePackLoader to validate and merge policy files. */
    public function __construct(array $settings)
    {
        $this->settings = $settings;
    }

    public function settings(): array
    {
        return $this->settings;
    }

    public function classifier(): Classifier
    {
        return new Classifier(
            $this->lexicon(),
            $this->settings['thresholds'] ?? [],
            $this->settings['detection']['mrn_masks'] ?? [],
            $this->settings['severity'] ?? []
        );
    }

    public function patterns(): PatternSet
    {
        return PatternSet::default($this->settings['detection']['mrn_patterns'] ?? []);
    }

    public function valueScanner(): ValueScanner
    {
        return new ValueScanner($this->patterns(), new FieldAnalyzer(
            $this->lexicon(),
            $this->settings['detection']['mrn_masks'] ?? []
        ));
    }

    private function lexicon(): Lexicon
    {
        return Lexicon::from_policy($this->settings['lexicon'] ?? []);
    }
}
