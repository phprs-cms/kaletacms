<?php

declare(strict_types=1);

// 4.3.2: Core\UntouchedDrafts finds the drafts made only by opening the builder by the end of their JSON – what
// Build::fromText writes keeps the empty keys, what Build::sanitize lets through (every save, template and import) does not.
// When this changes, a page only opened in the builder is an "unpublished change" again.
use Kaleta\Builder\Build;

$t7380Tail = Kaleta\Core\UntouchedDrafts::STARTING_END;
$t7380End = fn (array $build): string => substr(Build::toJson($build), -strlen($t7380Tail));
$t7380Start = Build::fromText('Praha & „okolí“ <1>', '<p>Text</p>');
check('4.3.2: the end of a starting draft is the same for every page', [$t7380End($t7380Start), $t7380End(Build::fromText('', '<ul><li>"a"</li></ul>'))], array_fill(0, 2, $t7380Tail));
$t7380Old = $t7380Start; // before 3.58 the text had no key "odkazy"
unset($t7380Old['deti'][0]['deti'][1]['obsah']['odkazy']);
check('4.3.2: a saved draft ends differently, even one that says the same', $t7380End(Build::sanitize($t7380Start)[0]) === $t7380End($t7380Start), false);
$t7380Method = new ReflectionMethod(Kaleta\Core\UntouchedDrafts::class, 'startingText');
check('4.3.2: the title and the text come back from a starting draft', $t7380Method->invoke(null, Build::toJson($t7380Start)), ['title' => 'Praha & „okolí“ <1>', 'text' => '<p>Text</p>']);
check('4.3.2: a starting draft of a release before 3.58 is found too', [str_contains(Build::toJson($t7380Old), 'odkazy'), $t7380End($t7380Old), $t7380Method->invoke(null, Build::toJson($t7380Old))['text'] ?? null], [false, $t7380Tail, '<p>Text</p>']);
$t7380Other = $t7380Start;
$t7380Other['deti'][0]['deti'][1]['deti'] = [['id' => 'abc', 'typ' => 'text', 'obsah' => ['html' => '<p>More</p>']]];
check('4.3.2: a draft with anything more is somebody\'s work', $t7380Method->invoke(null, Build::toJson($t7380Other)), null);
