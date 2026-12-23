<?php

declare(strict_types=1);

// 4.3.1: {{salary_min}}–{{salary_max}} with only one end filled in is one figure, not a figure with a dash.
use Kaleta\Builder\Collections;

$r7362 = fn (string $min, string $max, string $target = 'html', string $text = '<p><strong>Salary:</strong> {{salary_min}}–{{salary_max}} {{salary_unit}}</p>'): string
    => strip_tags(Collections::fill($text, $target, ['salary_min' => [$min, 'text'], 'salary_max' => [$max, 'text'], 'salary_unit' => ['per month', 'text']]));
foreach (['html', 'inline', 'text'] as $r7362Target) {
    check("4.3.1: a salary with both ends, only the lower, only the upper and none ($r7362Target)", [$r7362('30,000', '45,000', $r7362Target), $r7362('30,000', '', $r7362Target), $r7362('', '45,000', $r7362Target), $r7362('', '', $r7362Target)],
        ['Salary: 30,000–45,000 per month', 'Salary: 30,000 per month', 'Salary: 45,000 per month', 'Salary:  per month']);
}
check('4.3.1: … a zero is a value, a dash with spaces, a hyphen, a chain and an address stay as written', [
    $r7362('0', '5', 'html', '{{salary_min}}–{{salary_max}}'), $r7362('1', '', 'html', '{{salary_min}} – {{salary_max}}'), $r7362('1', '', 'html', '{{salary_min}}-{{salary_max}}'),
    $r7362('1', '', 'html', '{{salary_min}}–{{salary_max}}–{{salary_unit}}'), $r7362('a', '', 'odkaz', '/x/{{salary_min}}–{{salary_max}}'),
], ['0–5', '1 – ', '1-', '1––per month', '/x/a–']);
check('4.3.1: … the values stay escaped and are not read as tags', Collections::fill('{{a}}–{{b}}', 'html', ['a' => ['<b>{{b}}–{{c}}</b>', 'text'], 'b' => ['', 'text'], 'c' => ['C', 'text']]), '&lt;b&gt;{{b}}–{{c}}&lt;/b&gt;');
check('4.3.1: … a tag that belongs to somebody else is left with its dash', Collections::fill('{{a}}–{{other}}', 'html', ['a' => ['1', 'text']], true), '1–{{other}}');
