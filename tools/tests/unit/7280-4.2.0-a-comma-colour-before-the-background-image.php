<?php

declare(strict_types=1);

// 4.2.0: "background: rgba(0,0,0,.5) url(own media) …" – a colour written with commas before the image keeps the image too.
use Kaleta\Builder\BackgroundShorthand;
use Kaleta\Builder\HtmlConverter;

$t7280 = function (string $value): array {
    $c = HtmlConverter::convert('<style>.band { background: ' . $value . ' }</style>', true);

    return [$c['tridy_styl']['band']['zaklad']['obrazek_pozadi'] ?? null, $c['tridy']['band'] ?? null, count($c['hlaseni'])];
};
check('4.2.0: a comma colour before the image gives the same class as after it', array_map($t7280, ['rgba(0,0,0,.5) url(/media/x.jpg) center/cover', 'hsla(210, 50%, 20%, 0.6) url("/media/x.jpg") center/cover', 'rgb(1,2,3) no-repeat url(/media/x.jpg)']),
    array_map($t7280, ['url(/media/x.jpg) rgba(0,0,0,.5) center/cover', 'url("/media/x.jpg") hsla(210, 50%, 20%, 0.6) center/cover', 'url(/media/x.jpg) rgb(1,2,3) no-repeat']));
check('4.2.0: … with the image and the colour', [$t7280('rgba(0,0,0,.5) url(/media/x.jpg) center/cover')[0], BackgroundShorthand::longhands('background: rgba(0,0,0,.5) url(/media/x.jpg)')],
    ['/media/x.jpg', ['background-image: url(/media/x.jpg)', 'background-color: rgba(0,0,0,.5)']]);
check('4.2.0: a second layer, an overlay, another site, a way out of media and an image inside a function stay out', array_map(fn (string $v): ?array => BackgroundShorthand::longhands('background: ' . $v), [
    'rgba(0,0,0,.5), url(/media/x.jpg)', 'linear-gradient(red, blue), url(/media/x.jpg)', 'linear-gradient(red, blue) url(/media/x.jpg)', 'rgba(0,0,0,.5) url(https://cdn.example/x.jpg)', 'rgba(0,0,0,.5) url(/media/../config.php)',
    'calc(1px, url(/media/x.jpg))', 'image-set(url(/media/a.jpg) 1x, url(/media/x.jpg) 2x)', 'url(/media/a.jpg) url(/media/x.jpg)', 'rgba(0,0,0,.5 url(/media/x.jpg)', 'red; } url(/media/x.jpg)', 'red } url(/media/x.jpg)',
]), array_fill(0, 11, null));
