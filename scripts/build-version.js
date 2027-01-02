/* eslint-disable no-console */
// Adapted from RRZE-Webteam/rrze-multisite-manager (GPLv3), scripts/build-version.js
'use strict';

var fs = require('fs');
var path = require('path');

function readJson(filePath) {
    var raw = fs.readFileSync(filePath, 'utf8');
    return JSON.parse(raw);
}

function writeJson(filePath, obj) {
    var out = JSON.stringify(obj, null, 2) + '\n';
    fs.writeFileSync(filePath, out, 'utf8');
}

function parseSemver(version) {
    var m = version.match(/^(\d+)\.(\d+)\.(\d+)(?:-([0-9A-Za-z.-]+))?$/);
    if (!m) {
        throw new Error('Invalid semver: ' + version);
    }

    return {
        major: parseInt(m[1], 10),
        minor: parseInt(m[2], 10),
        patch: parseInt(m[3], 10),
        prerelease: m[4] || ''
    };
}

function formatSemver(v) {
    var base = String(v.major) + '.' + String(v.minor) + '.' + String(v.patch);
    if (v.prerelease) {
        return base + '-' + v.prerelease;
    }
    return base;
}

function bumpDev(version) {
    var v = parseSemver(version);

    if (!v.prerelease) {
        v.prerelease = '1';
        return formatSemver(v);
    }

    var m = v.prerelease.match(/^(\d+)$/);
    if (!m) {
        v.prerelease = '1';
        return formatSemver(v);
    }

    var n = parseInt(m[1], 10);
    v.prerelease = String(n + 1);

    return formatSemver(v);
}

function bumpProd(version) {
    var v = parseSemver(version);

    v.prerelease = '';
    v.patch = v.patch + 1;

    return formatSemver(v);
}

function bumpRelease(version) {
    var v = parseSemver(version);

    v.prerelease = '';
    v.minor = v.minor + 1;
    v.patch = 0;

    return formatSemver(v);
}

function getNextVersion(mode, currentVersion) {
    if (mode === 'dev') {
        return bumpDev(currentVersion);
    }

    if (mode === 'prod') {
        return bumpProd(currentVersion);
    }

    if (mode === 'release') {
        return bumpRelease(currentVersion);
    }

    throw new Error('Unsupported mode: ' + mode);
}

function main() {
    var mode = process.argv[2];
    if (mode !== 'dev' && mode !== 'prod' && mode !== 'release' && mode !== 'sync') {
        console.error('Usage: node scripts/build-version.js dev|prod|release|sync');
        process.exit(1);
    }

    var root = path.resolve(__dirname, '..');
    var packagePath = path.join(root, 'package.json');
    var pkg = readJson(packagePath);

    if (!pkg.version || typeof pkg.version !== 'string') {
        throw new Error('package.json has no valid version');
    }

    var current = pkg.version;
    var next = mode === 'sync' ? current : getNextVersion(mode, current);

    if (mode !== 'sync') {
        pkg.version = next;
        writeJson(packagePath, pkg);
    }

    var lockPath = path.join(root, 'package-lock.json');
    if (fs.existsSync(lockPath)) {
        var lock = readJson(lockPath);
        lock.version = next;
        lock.packages[''].version = next;
        writeJson(lockPath, lock);
    }
    require('./build-readme')(pkg);

    if (mode === 'sync') {
        console.log('Version metadata synchronized: ' + current);
    } else {
        console.log('Version bumped (' + mode + '): ' + current + ' -> ' + next);
    }
}

main();
