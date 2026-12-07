<?php

declare(strict_types=1);

use Kaleta\Core\SettingsRules;
use Kaleta\Core\StatsGate;
use Kaleta\Front\Seo;
use Kaleta\Mcp\Translator;

/* ---------- 4.0.5: AI crawlers in three ways – everything, answers without training, nothing ---------- */

$u6230Old = ['GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-User', 'anthropic-ai', 'PerplexityBot', 'Perplexity-User', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'Bytespider',
    'Amazonbot', 'meta-externalagent', 'cohere-ai']; // what "disallow" blocked up to 4.0.4
$u6230All = Seo::blockedAiBots('zakazat');
$u6230Training = Seo::blockedAiBots('jen_hledani');
check('4.0.5 AI crawlers: allow blocks nobody; disallow still blocks every robot of 4.0.4; answers only blocks training robots and no robot of AI search or of a person\'s request', [
    Seo::blockedAiBots('povolit'), Seo::blockedAiBots(''), array_values(array_diff($u6230Old, $u6230All)), array_values(array_diff($u6230Training, $u6230All)),
    array_values(array_intersect(['OAI-SearchBot', 'ChatGPT-User', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot', 'Perplexity-User', 'meta-webindexer', 'Amzn-SearchBot', 'MistralAI-Index', 'DuckAssistBot'], $u6230Training)),
    array_values(array_diff(['GPTBot', 'ClaudeBot', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'Bytespider', 'Amazonbot', 'meta-externalagent', 'MistralAI-Training', '__usage_ai-training'], $u6230Training)),
], [[], [], [], [], [], []]);
check('4.0.5 AI crawlers: every name is a valid robots.txt token (letters, _ and -), listed once; ordinary search engines and link previews are in no list', [
    array_values(array_filter($u6230All, fn (string $bot): bool => preg_match('/^[A-Za-z_-]+$/D', $bot) !== 1)), count($u6230All) === count(array_unique(array_map(strtolower(...), $u6230All))),
    array_values(array_intersect(array_map(strtolower(...), $u6230All), ['*', 'googlebot', 'googleother', 'bingbot', 'applebot', 'seznambot', 'duckduckbot', 'yandex', 'facebookexternalhit'])),
], [[], true, []]);
check('4.0.5 AI crawlers: the setting takes the third value, over MCP as search_only; allow and block as before, anything else is refused', [
    SettingsRules::verifyValue('ai_crawlers', 'jen_hledani'), Translator::settingValue('ai_crawlers', 'search_only'), Translator::settingValue('ai_crawlers', 'allow'), Translator::settingValue('ai_crawlers', 'block'),
    SettingsRules::verifyValue('ai_crawlers', 'training_only'),
], ['jen_hledani', 'jen_hledani', 'povolit', 'zakazat', null]);
check('4.0.5 AI crawlers: the statistics know every one of these robots by its name alone, without an address in its description (the signal __usage_ai-training never visits)',
    array_values(array_filter(array_diff($u6230All, ['__usage_ai-training']), fn (string $bot): bool => !StatsGate::isBot('Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; ' . $bot . '/0.1) Chrome/140.0.0.0 Safari/537.36'))), []);
