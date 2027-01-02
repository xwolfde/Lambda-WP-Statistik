'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

process.chdir(path.resolve(__dirname, '..'));

function read(file) {
    return fs.readFileSync(file, 'utf8');
}

function checkSources(asset) {
    const map = JSON.parse(read(asset + '.map'));
    assert.ok(!map.sourceRoot && map.sources.length > 0, asset);
    assert.equal(map.sources.length, map.sourcesContent.length);
    for (const [index, source] of map.sources.entries()) {
        assert.ok(/^\.\.\/\.\.\/(src\/(js|sass)\/[\w./-]+|node_modules\/qrcode-generator\/dist\/qrcode\.mjs)$/.test(source)
            && !source.slice(6).includes('..'), 'Unerwartete Quelle in ' + asset);
        const file = path.resolve(path.dirname(asset), source);
        assert.ok(read(file) === map.sourcesContent[index], 'Veraltete Quelle in ' + asset + ' ' + source);
    }
    if (asset.endsWith('.js')) {
        const notice = read('scripts/qrcode-generator.LICENSE.txt').trim().replaceAll('\r', '');
        assert.ok(notice.length && read(asset).replaceAll('\r', '').includes(notice), asset);
    }
    console.log(asset, map.sources.length, 'Quellen geprüft');
}

function checkPng(file) {
    const data = fs.readFileSync(file);
    assert.equal(data.subarray(0, 8).toString('hex'), '89504e470d0a1a0a');
    let offset = 8;
    let chunk;
    while (offset < data.length) {
        chunk = data.toString('latin1', offset + 4, offset + 8);
        assert.ok(['IHDR', 'pHYs', 'IDAT', 'IEND', 'sRGB', 'gAMA'].includes(chunk), file + ' ' + chunk);
        offset += data.readUInt32BE(offset) + 12;
        if (chunk === 'IEND') {
            break;
        }
    }
    assert.equal(chunk, 'IEND');
    assert.equal(offset, data.length);
}

function versions(packages) {
    return packages.map(function identify(pkg) {
        return pkg.name + '@' + pkg.version;
    }).sort();
}

assert.deepEqual(versions(JSON.parse(read('composer.lock')).packages),
    versions(JSON.parse(read('vendor/composer/installed.json')).packages));
for (const file of ['LICENSE', 'vendor/composer/LICENSE', 'vendor/pragmarx/google2fa/LICENSE.md',
    'vendor/paragonie/constant_time_encoding/LICENSE.txt']) {
    assert.ok(read(file).trim().length, file);
}
for (const asset of ['build/css/app.css', 'build/js/app.js', 'build/js/theme.js']) {
    checkSources(asset);
}
checkPng('assets/logo.png');
console.log('Lokale Prüfung erfolgreich. Bildinhalte, Freigaben und Produktionspaket separat prüfen.');
