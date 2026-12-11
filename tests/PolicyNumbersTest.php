<?php

use Bpmore\FormMarshalCore\Rules\RulePackLoader;

it('preserves leading zeros in labels and reads decimal retention days', function () {
    $path = sys_get_temp_dir() . '/form-marshal-' . bin2hex(random_bytes(8)) . '.yaml';
    try {
        file_put_contents($path, "version: 1\nlexicon:\n  allowlist: [030, '0030', -030]\nretention:\n  default_days: 30\n");
        $settings = RulePackLoader::load([$path])->settings();

        expect($settings['lexicon']['allowlist'])->toBe(['030', '0030', '-030']);
        expect($settings['retention']['default_days'])->toBe(30);
    } finally {
        unlink($path);
    }
});

it('rejects a leading-zero integer setting without shortening the retention period', function () {
    $path = sys_get_temp_dir() . '/form-marshal-' . bin2hex(random_bytes(8)) . '.yaml';
    try {
        file_put_contents($path, "version: 1\nretention:\n  default_days: 030\n");
        expect(fn () => RulePackLoader::load([$path]))->toThrow(InvalidArgumentException::class, 'retention.default_days');
    } finally {
        unlink($path);
    }
});
