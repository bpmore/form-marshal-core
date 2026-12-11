<?php

declare(strict_types=1);

namespace Bpmore\FormMarshalCore\Rules;

use Bpmore\FormMarshalCore\Detection\Classifier;
use Bpmore\FormMarshalCore\Detection\Patterns\Mrn;
use Composer\InstalledVersions;
use InvalidArgumentException;
use Bpmore\FormMarshalCore\Vendor\Symfony\Component\Yaml\Yaml;

final class RulePackLoader
{
    /** Read trusted local policy files in order. Identically named scalar settings use the last value. */
    public static function load(array $sources = ['default']): RulePack
    {
        $settings = [];
        foreach ($sources as $source) {
            if (!is_string($source) || trim($source) === '') {
                throw new InvalidArgumentException('Supply a rule pack name or local path.');
            }
            $path = self::resolve($source);
            $text = file_get_contents($path);
            if ($text === false) {
                throw new InvalidArgumentException('The rule pack could not be read.');
            }
            $data = strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'json'
                ? json_decode($text, true, 512, JSON_THROW_ON_ERROR)
                : self::parseYaml($text);
            if (!is_array($data) || ($data['version'] ?? null) !== 1) {
                throw new InvalidArgumentException('Set the rule pack version to 1.');
            }
            unset($data['version']);
            self::check($data);
            $settings = self::merge($settings, $data);
        }

        // File packs extend the built-in MRN rule. The legacy detector also accepts a replacement list.
        if (!empty($settings['detection']['mrn_patterns'])) {
            $patterns = $settings['detection']['mrn_patterns'];
            $settings['detection']['mrn_patterns'] = array_values(array_unique(array_merge([Mrn::DEFAULT_PATTERN], $patterns)));
        }
        return new RulePack($settings);
    }

    private static function parseYaml(string $text)
    {
        require_once dirname(__DIR__) . '/Vendor/deprecation.php';
        return Yaml::parse($text);
    }

    private static function resolve(string $source): string
    {
        if ($source === 'default') {
            return dirname(__DIR__, 2) . '/rules/default.yaml';
        }
        if (strpos($source, '://') !== false) {
            throw new InvalidArgumentException('Rule packs must be local files.');
        }
        if (!is_file($source) && !is_dir($source) && class_exists(InstalledVersions::class)
            && method_exists(InstalledVersions::class, 'getInstallPath') && InstalledVersions::isInstalled($source)) {
            $source = InstalledVersions::getInstallPath($source) ?? '';
        }
        if (is_dir($source)) {
            $source = $source . '/rules.yaml';
        }
        if (!is_file($source) || !is_readable($source)
            || !in_array(strtolower(pathinfo($source, PATHINFO_EXTENSION)), ['yaml', 'yml', 'json'], true)) {
            throw new InvalidArgumentException('Supply a readable YAML or JSON file, or a directory containing rules.yaml.');
        }
        return $source;
    }

    private static function check(array $data): void
    {
        $sections = [
            'thresholds' => array_keys(Classifier::DEFAULT_THRESHOLDS),
            'severity' => ['clear', 'pii', 'phi', 'phi_instrument'],
            'lexicon' => ['identifier', 'health', 'remove', 'allowlist', 'personal_email_domains'],
            'detection' => ['mrn_patterns', 'mrn_masks'],
            'retention' => ['enabled', 'default_days'],
            'messages' => ['blocked_form', 'value_rejected', 'cp_alert'],
        ];
        if (array_diff_key($data, $sections)) {
            throw new InvalidArgumentException('The rule pack contains an unknown section.');
        }
        foreach ($data as $section => $fields) {
            if (!is_array($fields) || array_diff(array_keys($fields), $sections[$section])) {
                throw new InvalidArgumentException('Invalid settings in ' . $section . '.');
            }
        }
        foreach ($data['thresholds'] ?? [] as $threshold) {
            if ((!is_float($threshold) && !is_int($threshold)) || !is_finite((float) $threshold) || $threshold < 0 || $threshold > 1) {
                throw new InvalidArgumentException('A threshold must be a number between 0 and 1.');
            }
        }
        foreach ($data['severity'] ?? [] as $severity) {
            if (!in_array($severity, ['low', 'moderate', 'high', 'critical'], true)) {
                throw new InvalidArgumentException('Unknown severity level.');
            }
        }
        foreach ($data['lexicon'] ?? [] as $key => $terms) {
            if ($key === 'identifier') {
                if (!is_array($terms)) {
                    throw new InvalidArgumentException('Group identifier terms by tag.');
                }
                foreach ($terms as $tag => $list) {
                    if (!is_string($tag) || trim($tag) === '') {
                        throw new InvalidArgumentException('Each identifier rule needs a tag.');
                    }
                    self::checkStrings($list);
                }
            } elseif ($key === 'health') {
                self::checkHealthTerms($terms);
            } else {
                self::checkStrings($terms);
            }
        }
        foreach ($data['detection'] ?? [] as $rules) {
            self::checkStrings($rules);
        }
        foreach ($data['detection']['mrn_patterns'] ?? [] as $regex) {
            if (!Mrn::valid_pattern($regex)) {
                throw new InvalidArgumentException('Invalid medical record number pattern.');
            }
        }
        foreach ($data['messages'] ?? [] as $key => $message) {
            if ($key === 'cp_alert' && $message === null) {
                continue;
            }
            if (!is_string($message) || trim($message) === '') {
                throw new InvalidArgumentException('Supply nonempty message text.');
            }
        }
        $retention = $data['retention'] ?? [];
        if (array_key_exists('enabled', $retention) && !is_bool($retention['enabled'])) {
            throw new InvalidArgumentException('Set retention.enabled to true or false.');
        }
        if (array_key_exists('default_days', $retention) && $retention['default_days'] !== null
            && (!is_int($retention['default_days']) || $retention['default_days'] < 1)) {
            throw new InvalidArgumentException('Set retention.default_days to a positive integer or null.');
        }
    }

    private static function checkHealthTerms($terms): void
    {
        if (!is_array($terms) || array_values($terms) !== $terms) {
            throw new InvalidArgumentException('Supply a list of health terms.');
        }
        foreach ($terms as $term) {
            if (is_string($term) && trim($term) !== '') {
                continue;
            }
            if (!is_array($term) || array_diff(array_keys($term), ['term', 'weight', 'stem'])
                || !is_string($term['term'] ?? null) || trim($term['term']) === ''
                || (!is_int($term['weight'] ?? null) && !is_float($term['weight'] ?? null))
                || !is_finite((float) $term['weight']) || $term['weight'] < 0 || $term['weight'] > 1
                || (array_key_exists('stem', $term) && !is_bool($term['stem']))) {
                throw new InvalidArgumentException('Supply health terms as text or as a term with a weight and optional stem flag.');
            }
        }
    }

    private static function checkStrings($list): void
    {
        if (!is_array($list) || array_values($list) !== $list) {
            throw new InvalidArgumentException('Supply a list of terms or patterns.');
        }
        foreach ($list as $term) {
            if (!is_string($term) || trim($term) === '') {
                throw new InvalidArgumentException('Each term or pattern must be a nonempty string.');
            }
        }
    }

    private static function merge(array $base, array $extra): array
    {
        foreach ($extra as $key => $value) {
            if (!is_array($value) || !isset($base[$key])) {
                $base[$key] = $value;
            } elseif ($value && array_values($value) === $value) {
                $base[$key] = array_values(array_unique(array_merge($base[$key], $value), SORT_REGULAR));
            } else {
                $base[$key] = self::merge($base[$key], $value);
            }
        }
        return $base;
    }
}
