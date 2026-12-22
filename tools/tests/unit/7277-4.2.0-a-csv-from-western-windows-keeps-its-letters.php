<?php

declare(strict_types=1);

// 4.2.0: a CSV Excel saved on a French, Spanish or German Windows (cp1252) is not read as Windows-1250; Central European files are read as before.
use Kaleta\Admin\Modules\Redirects;

$t7277 = function (string $encoding, array $texts): array {
    $wrong = [];
    foreach ($texts as $text) {
        $bytes = iconv('UTF-8', $encoding, $text);
        if ($bytes === false || Redirects::toUtf8($bytes) !== $text) {
            $wrong[] = $text;
        }
    }

    return $wrong;
};
check('4.2.0: a Windows-1252 CSV keeps its letters', $t7277('Windows-1252', [
    "FR1;10,50;Crème brûlée;À côté du château\nFR2;3;Fenêtre à la française;pièce",
    'Pièce détachée;à commander',
    'Tornillo para niños;señal;baño;¿cuánto?',
    'Instalação de portão;maçã;não',
    'Qualità superiore;caffè;più',
    'Kies für den Hof;10 m³;Größe 5 m²',
    'Rør på stål;blå',
]), []);
check('4.2.0: Windows-1250 files are read as before', $t7277('Windows-1250', [
    'Příliš žluťoučký kůň;úpěl ďábelské ódy', 'PŘÍLIŠ ŽLUŤOUČKÝ KŮŇ', 'Kryt Citroën;černý', 'Čistič Citroën;façade', 'Vŕtačka;stĺp;môj kôň;ľan', 'č. 12;délka', 'klíč;háček', 'Dodávka Poznań;černá', 'Győr;černý;modrá',
    'Baťa;kůže', 'Gdańsk;modrá', 'Zażółć gęślą jaźń', 'Krzesło;stół', 'Árvíztűrő tükörfúrógép', 'Čaša;ćevapi;đak', 'Ţiglă;şurub;mână', 'Délka;šířka;výška', 'Montáž;práce', 'Müller;Straße',
]), []);
// every single Czech and Slovak word of the dictionaries, alone and together: the worst case for a guess
$t7277Words = [];
foreach (['admin-cs', 'cs', 'sk'] as $t7277File) {
    foreach ((array) require __DIR__ . '/../../../system/jazyky/' . $t7277File . '.php' as $t7277Text) {
        if (is_string($t7277Text) && ($t7277Bytes = @iconv('UTF-8', 'Windows-1250', $t7277Text)) !== false && iconv('Windows-1250', 'UTF-8', $t7277Bytes) === $t7277Text) {
            $t7277Words[] = $t7277Text;
        }
    }
}
check('4.2.0: every Czech and Slovak text of the dictionaries (' . (count($t7277Words) > 5000 ? 'thousands' : count($t7277Words)) . ') comes back from Windows-1250', array_slice($t7277('Windows-1250', $t7277Words), 0, 5), []);
check('4.2.0: UTF-8 stays UTF-8', Redirects::toUtf8('Crème; příliš'), 'Crème; příliš');
