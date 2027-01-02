// Adapted from RRZE-Webteam/rrze-multisite-manager (GPLv3), scripts/build-readme.js
'use strict';

var fs = require('fs');
var path = require('path');

function readJson(filePath) {
    var raw = fs.readFileSync(filePath, 'utf8');
    return JSON.parse(raw);
}

function buildReadme(pkg) {
    const root = path.resolve(__dirname, '..');
    const url = pkg.repository.url;
    const project = new URL(url).pathname;
    const shields = 'https://img.shields.io/github';
    const badges = [
        `[![Version](https://img.shields.io/badge/Version-${pkg.version.replaceAll('-', '--')}-blue)](package.json)`,
        `[![Letzter Commit](${shields}/last-commit${project}?label=Letzter+Commit)](${url}/commits/)`,
        `[![GitHub License](${shields}/license${project})](LICENSE)`,
        `[![GitHub issues](${shields}/issues${project})](${pkg.bugs.url})`
    ];
    const metadata = [
        '## Systemanforderungen',
        `- PHP ${pkg.required.php.replace(/^>=/, 'ab ')}\n- MySQL ${pkg.required.mysql.replace(/^>=/, 'ab ')}`,
        '## Autor',
        `[${pkg.author.name}](${pkg.author.url}) · <${pkg.author.email}>`,
        '## Contributors'
    ];
    for (const person of pkg.contributors) {
        metadata.push(`* [${person.name}](${person.url})`);
    }
    metadata.push('## Lizenz', `[${pkg.license}](LICENSE) – GNU General Public License, Version 3. [Drittanbieter](docs/BETRIEB.md#drittanbieter) und [Datenschutz](docs/DATENSCHUTZ.md).`);
    const template = fs.readFileSync(path.join(__dirname, 'README.template.md'), 'utf8');
    const body = template.replace('{{metadata}}', metadata.join('\n\n'));
    const output = [badges.join(' '), '<!-- Generiert aus package.json und scripts/README.template.md -->',
        '# ' + pkg.title, pkg.description, body.trim()].join('\n\n');
    fs.writeFileSync(path.join(root, 'README.md'), output + '\n', 'utf8');
}

module.exports = buildReadme;
if (require.main === module) {
    buildReadme(readJson(path.resolve(__dirname, '../package.json')));
}
