<?php

declare(strict_types=1);

/* ---------- 3.56 (C3): one block of known limits in the migrate_site prompt, the skill generated from it ---------- */
// The other rules of the prompt text (only real tools, parameters and terms; the order up to migration_report) are unit 1340's;
// that the plugin's SKILL.md is the generated skill is unit 1330's.
$c5242Text = Kaleta\Mcp\Prompts::get('migrate_site', ['old_url' => 'https://old.example'])['messages'][0]['content']['text'];
$c5242Limits = strpos($c5242Text, '**Known limits of a move**');
check('3.56 C3: the known limits stand once, at the end of section 9 before the hand-over, and section 10 points at them', [
    substr_count($c5242Text, 'Known limits of a move'), $c5242Limits > strpos($c5242Text, '## 9. Check the move'), $c5242Limits < strpos($c5242Text, '## 10. Hand over'),
    str_contains($c5242Text, 'what was not and why (the known limits above'),
], [1, true, true, true]);
check('3.56 C3: the block has its three groups and says which result key means what', (bool) preg_match(
    '/Not moved: comments, accounts, orders.*Changed on the way in:.*h1 into h2.*500 characters.*5,000.*read `dropped`.*Not compared by the report: forms on news items.*`dropped` is what the sanitizer removed, `errors` what it refused, `notes`/s',
    $c5242Text), true);
check('3.56 C3: the skill carries the same block', str_contains((string) Kaleta\Mcp\Prompts::skill('migrate-from-wordpress'), 'Known limits of a move'), true);
