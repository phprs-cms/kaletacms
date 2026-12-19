<?php

declare(strict_types=1);

// 4.1.4: an old parameter address typed by hand – ?page_id=N is the stored ?p=N, ?lang=<code> as the WordPress import writes it
use Kaleta\Core\RedirectRules;
use Kaleta\Core\RedirectSources;

check('4.1.4 redirects: ?p=, ?page_id= and ?lang= in every way a person writes them become the address the site looks up', array_map(RedirectRules::normalizeFrom(...), [
    '/?p=12', '?page_id=12', '/?page_id=12', 'https://old.example/?page_id=12', 'https://old.example?page_id=012', '/?lang=en', '?lang=EN', 'https://old.example/?lang=pt-br', ' /?page_id=7 ']),
    ['?p=12', '?p=12', '?p=12', '?p=12', '?p=12', '?lang=en', '?lang=en', '?lang=pt-br', '?p=7']);
check('4.1.4 redirects: those three are accepted, every other address with a query stays refused', array_map(fn (string $a): bool => RedirectRules::problem(RedirectRules::normalizeFrom($a), 'new') === null, [
    '/?p=12', '/?page_id=12', '/?lang=en', '/?page_id=0', '/?page_id=12&x=1', '/?page_id=1*', '/old?page_id=12', '/?lang=english-please-now-and-more', '/?lang=*', '/?product=x', '/index.php?id=5', '/?page_id=12#part']),
    [true, true, true, false, false, false, false, false, false, false, false, false]);
check('4.1.4 redirects: the stored form of an imported row stays what it was', array_map(RedirectSources::normalize(...), ['?p=123', '?lang=en', 'Blog/Článek']), ['?p=123', '?lang=en', 'blog/článek']);
