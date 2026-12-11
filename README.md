# Form Marshal Core

Form Marshal Core checks a form's fields for identifying and health information. Platform adapters supply the field definitions, form context, and any entries selected for scanning. All checks run locally.

The Composer package is `bpmore/form-marshal-core`. It requires PHP 7.4 or later and the ctype extension. ```sh
composer require bpmore/form-marshal-core
```

## Classify a form

```php
use Bpmore\FormMarshalCore\Detection\Classifier;
use Bpmore\FormMarshalCore\Detection\Lexicon;

$classifier = new Classifier(Lexicon::default());
$finding = $classifier->classify([
    'id' => 1,
    'title' => 'Contact',
    'fields' => [
        ['id' => 1, 'type' => 'email', 'label' => 'Email'],
    ],
]);

$finding->get_class();    // pii
$finding->get_severity(); // moderate
```

Supply a positive numeric ID for each field. The classifier also reads `adminLabel`, `description`, `placeholder`, masks, and `choices` with a `text` key. Optional `FormContext` data describes related pages, notification routing, and sampled detector counts. The adapter must set `stores_entries` and the form's `personalData` settings to report its storage behavior accurately.

The default rules preserve the behavior of Form Marshal for WordPress 0.8.0. The class can be `clear`, `pii`, `phi`, or `phi_instrument`. The separate severity can be `low`, `moderate`, `high`, or `critical`. Inspect `get_signals()` for the evidence behind the result.

## Scan a sample

```php
use Bpmore\FormMarshalCore\Detection\FieldAnalyzer;
use Bpmore\FormMarshalCore\Detection\Lexicon;
use Bpmore\FormMarshalCore\Detection\Patterns\PatternSet;
use Bpmore\FormMarshalCore\Detection\ValueScanner;

$scanner = new ValueScanner(PatternSet::default(), new FieldAnalyzer(Lexicon::default()));
$counts = $scanner->count_hits($entries, [1 => 'email', 2 => 'textarea']);
```

Each entry is an array of scalar values keyed by field ID. Keys such as `2.1` and `2.2` belong to field 2. Each detector counts at most once per entry and field. The scan examines up to 16,384 bytes per value. It returns only field IDs, detector IDs, and counts. An adapter can pass these counts back to the classifier through `FormContext::with_sample(new SampleResult(count($entries), $counts))`.

## Load a policy file

Use `RulePackLoader::load(['default', $path])` from the `Bpmore\FormMarshalCore\Rules` namespace. Pass local YAML or JSON files in order, a directory containing `rules.yaml`, or the name of an installed Composer package containing that file. WordPress installations without Composer can use a local path. Load from trusted configuration. The result exposes `classifier()`, `patterns()`, `valueScanner()` and `settings()`.

Every file declares `version: 1`. Lists of terms and patterns accumulate. A later scalar setting overrides an earlier one. Pick a native class under `severity` to set the risk level for forms in that class. The `thresholds` map accepts the classifier's five native cutoff names. The `lexicon` section accepts extra health terms, identifier terms grouped by tag, terms to remove, allowlisted labels and extra personal email domains. File-pack medical record patterns extend the generic detector. WordPress settings passed directly to its original detector retain their replacement behavior.

The regular classifier and detectors supply the built-in generic vocabulary. The default pack leaves retention off. A pack may provide retention and message defaults for a platform adapter to apply. Loading a file does not delete or store data. See [an example policy](https://github.com/bpmore/form-marshal-core/blob/main/tests/Fixtures/packs/sample-policy-pack/rules.yaml).

Both platforms use the same built-in policy reader, including on PHP 7.4. A YAML label such as `030` or `'030'` keeps its leading zero. For an integer setting such as retention days, write `30`. The reader rejects `default_days: 030` as text.

### Maintaining the policy reader

The bundled copy of Symfony YAML is generated from [its locked Composer inputs](https://github.com/bpmore/form-marshal-core/blob/main/tools/yaml-reader/composer.lock). The [scalar patch](https://github.com/bpmore/form-marshal-core/blob/main/tools/yaml-reader/leading-zero.patch) applies modern leading-zero handling to the PHP 7.4-compatible parser. The build also isolates the reader and its deprecation helper so it can run alongside the host application's libraries. The source licenses are in `src/Vendor`.

To rebuild, use PHP, Composer, Bash, patch, rsync and the [PHP-Scoper 0.18.20 release PHAR](https://github.com/humbug/php-scoper/releases/tag/0.18.20). Run the following from the package directory, then run the package tests and check the resulting diff.

```sh
tools/yaml-reader/rebuild.sh /path/to/php-scoper.phar
```


## Run the tests

From a source checkout with PHP 8.3 or 8.4, run `composer install` and `composer test`. The test suite includes synthetic fixtures and reference results from Form Marshal for WordPress.
