<?php

declare(strict_types=1);

use Xwolf\Lambda\HttpGuard;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/includes/autoload.php';

function checkHttp(bool $condition, string $test): void {
    if (!$condition) {
        throw new RuntimeException($test);
    }
    echo "OK $test\n";
}

$get = ['REQUEST_METHOD'=>'GET'];
$post = ['REQUEST_METHOD'=>'POST','CONTENT_TYPE'=>'application/x-www-form-urlencoded'];
$form = ['action'=>'profile','display_name'=>'Müller'];
checkHttp(HttpGuard::status($get, ['range'=>['energy'=>'month'],'curves'=>['ambient']], [], []) === 200,
    'Dashboardfilter');
checkHttp(HttpGuard::status(['REQUEST_METHOD'=>'HEAD'], [], [], []) === 200
    && HttpGuard::status(['REQUEST_METHOD'=>'PUT'], [], [], []) === 405, 'HTTP-Methoden');
checkHttp(HttpGuard::status($post, [], $form, []) === 200
    && HttpGuard::status(['HTTP_SEC_FETCH_SITE'=>'same-origin'] + $post, [], $form, []) === 200,
    'Formulare mit und ohne Fetch-Metadaten');
foreach (['cross-site','same-site'] as $site) {
    checkHttp(HttpGuard::status(['HTTP_SEC_FETCH_SITE'=>$site] + $post, [], $form, []) === 403, $site);
}
checkHttp(HttpGuard::status(['CONTENT_TYPE'=>'text/plain'] + $post, [], $form, []) === 415, 'Formulartyp');
checkHttp(HttpGuard::status($get, ['range'=>[['day']]], [], []) === 400
    && HttpGuard::status($post, [], ['name'=>"\0"] + $form, []) === 400
    && HttpGuard::status($post, [], ['name'=>"\xff"] + $form, []) === 400, 'Struktur und Zeichensatz');
checkHttp(HttpGuard::status($post, [], $form, ['logo'=>['error'=>0]]) === 400
    && !HttpGuard::upload(['name'=>'demo','error'=>0,'tmp_name'=>__FILE__,'size'=>filesize(__FILE__)], 50000),
    'Uploadzuordnung und Herkunft');
$_SESSION = ['csrf'=>bin2hex(random_bytes(32))];
checkHttp(HttpGuard::csrf($_SESSION['csrf']) && !HttpGuard::csrf(null) && !HttpGuard::csrf([])
    && !HttpGuard::csrf('') && !HttpGuard::csrf('other'), 'CSRF-Abgleich');
checkHttp(HttpGuard::html("<&>\"'") === '&lt;&amp;&gt;&quot;&#039;', 'HTML-Text und Attributwerte');
