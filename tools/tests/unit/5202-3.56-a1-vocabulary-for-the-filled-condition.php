<?php

declare(strict_types=1);

/* ---------- 3.56 A1: the "filled" condition in English, and yes/no only for the sign-in rule ---------- */
$a562Cs = ['prihlaseni' => 'ano', 'vyplneno' => ['telefon', 'email']];
$a562En = Kaleta\Mcp\Vocabulary::elementToEnglish(['typ' => 'nadpis', 'podminky' => $a562Cs])['conditions'] ?? null;
check('3.56 A1: Vocabulary – vyplneno is "filled" both ways; the field keys are not translated', [
    $a562En, Kaleta\Mcp\Vocabulary::elementToCzech(['type' => 'heading', 'conditions' => $a562En])['podminky'] ?? null,
    Kaleta\Mcp\Vocabulary::elementToCzech(['type' => 'heading', 'conditions' => ['vyplneno' => ['telefon']]])['podminky'] ?? null, // the Czech key passes on input
], [['signed_in' => 'yes', 'filled' => ['telefon', 'email']], $a562Cs, ['vyplneno' => ['telefon']]]);
check('3.56 A1: Vocabulary – a field key named "yes" or "no" survives, a URL parameter named "yes" is no longer stored as "ano"; signed_in still maps yes/no', [
    Kaleta\Mcp\Vocabulary::elementToCzech(['type' => 'heading', 'conditions' => ['filled' => ['yes', 'no']]])['podminky'] ?? null,
    Kaleta\Mcp\Vocabulary::elementToCzech(['type' => 'heading', 'conditions' => ['url_parameter' => 'yes']])['podminky'] ?? null,
    Kaleta\Mcp\Vocabulary::elementToEnglish(['typ' => 'nadpis', 'podminky' => ['parametr' => 'ano']])['conditions'] ?? null,
    Kaleta\Mcp\Vocabulary::elementToCzech(['type' => 'heading', 'conditions' => ['signed_in' => 'no']])['podminky'] ?? null,
], [['vyplneno' => ['yes', 'no']], ['parametr' => 'yes'], ['url_parameter' => 'ano'], ['prihlaseni' => 'ne']]);
$a562Schema = Kaleta\Mcp\Vocabulary::schema(Kaleta\Builder\Build::schema());
check('3.56 A1: builder_schema names the condition in both languages', [
    str_contains((string) json_encode($a562Schema, JSON_UNESCAPED_UNICODE), '\"filled\":[\"phone\",\"email\"]'),
    str_contains((string) json_encode(Kaleta\Builder\Build::overview(Kaleta\Builder\Build::schema()), JSON_UNESCAPED_UNICODE), '\"vyplneno\":[\"telefon\",\"email\"]'),
], [true, true]);
