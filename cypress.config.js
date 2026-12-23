const { defineConfig } = require('cypress');

// Slow-motion mode (see cypress/support/slowDown.js). `0` disables it, which is
// what verification runs want; `npm run test:e2e:slow` sets a delay in ms.
const SLOW_MODE_MS = process.env.CYPRESS_SLOW_MODE_MS || 0;

module.exports = defineConfig({
    expose: {
        slowMode: SLOW_MODE_MS
    },
    e2e: {
        baseUrl: 'https://jitsi-admin.ddev.site',
        specPattern: 'cypress/e2e/**/*.cy.js',
        supportFile: 'cypress/support/e2e.js',
        fixturesFolder: 'cypress/fixtures',
        viewportWidth: 1366,
        viewportHeight: 900,
        video: false,
        screenshotOnRunFailure: true,
        retries: {
            runMode: 1,
            openMode: 0
        },
        setupNodeEvents(on, config) {
            // DDEV serves the app and the Keycloak realm over a self-signed
            // certificate; make the test runner and the browser accept it.
            process.env.NODE_TLS_REJECT_UNAUTHORIZED = '0';
            config.chromeWebSecurity = false;

            // Surfaces values from inside the browser in the run output, which is
            // the only channel available under `cypress run`.
            on('task', {
                log(message) {
                    // eslint-disable-next-line no-console
                    console.log(`  [task] ${message}`);

                    return null;
                }
            });

            return config;
        }
    }
});
