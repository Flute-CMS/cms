'use strict';
// Playwright for the tests/js suites: $PLAYWRIGHT_MODULE, then the e2e-sections
// install, then whatever node resolves (repo or global node_modules). A git
// worktree has no e2e-sections install, so it points PLAYWRIGHT_MODULE at one.
const path = require('path');

const candidates = [
    process.env.PLAYWRIGHT_MODULE,
    path.join(__dirname, '..', 'e2e-sections', 'node_modules', 'playwright'),
    'playwright',
].filter(Boolean);

for (const candidate of candidates) {
    try {
        module.exports = require(candidate);
        return;
    } catch (e) {
        if (e.code !== 'MODULE_NOT_FOUND') throw e;
    }
}

throw new Error(
    'Playwright not found. Run `npm ci` in tests/e2e-sections or set PLAYWRIGHT_MODULE=/path/to/node_modules/playwright',
);
