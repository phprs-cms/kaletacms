<?php

declare(strict_types=1);

use Kaleta\Builder\Style;

/* ---------- 4.1.4: save_classes brings a base rule without an image to a class that has one ---------- */

$u6896Logo = ['obrazek_pozadi' => '/media/x.png', 'velikost_pozadi' => 'vzor', 'poloha_pozadi' => 'top left'];
check('4.1.4: the stored image keeps the background-* declarations the new rule does not set', [
    Style::baseRuleOverImage(['zaklad' => $u6896Logo], 'color: red;', 'background-repeat: no-repeat; padding-left: 3rem;'),
    Style::baseRuleOverImage(['zaklad' => $u6896Logo], 'background-size: 2rem;', 'background-size: 24px; background-repeat: no-repeat; background-color: #123456;'),
    Style::baseRuleOverImage(['zaklad' => ['zobrazeni' => 'flex']], 'color: red;', 'background-repeat: no-repeat;'),
], [
    [['zaklad' => $u6896Logo], 'background-repeat: no-repeat; color: red;', true],
    [['zaklad' => $u6896Logo], 'background-repeat: no-repeat; background-size: 2rem;', true],
    [['zaklad' => ['zobrazeni' => 'flex']], 'color: red;', false],
]);
check('4.1.4: a rule with its own background takes the stored image away for good, the rest of the base and the states stay', [
    Style::baseRuleOverImage(['zaklad' => $u6896Logo + ['zobrazeni' => 'flex'], 'hover' => ['barva' => 'text']], 'background-image: none;', 'background-repeat: no-repeat;'),
    Style::baseRuleOverImage(['zaklad' => $u6896Logo], 'color: red; background: #123456;', ''),
], [
    [['zaklad' => ['zobrazeni' => 'flex'], 'hover' => ['barva' => 'text']], 'background-image: none;', false],
    [[], 'color: red; background: #123456;', false],
]);
