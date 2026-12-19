<?php

declare(strict_types=1);

/* ---------- 4.1.2: a choice written as a number ("1" to "5") is an answer like any other – the form refused it ---------- */
check('4.1.2 Form::options – the options are texts also when they are numbers', array_map(fn (string $type, string $key): array => Kaleta\Builder\Elements\Form::options(['typ' => $type, $key => "1\n5\nMore"]),
    ['vyber', 'volba', 'zaskrtnuti'], ['moznosti', 'moznosti_volby', 'moznosti_zaskrtnuti']), array_fill(0, 3, ['1', '5', 'More']));
