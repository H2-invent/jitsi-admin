/**
 * Optional slow-motion mode.
 *
 * Cypress has no built-in "slow down" switch, so this helper exposes a small
 * `cy.pauseForHumans()` step that specs sprinkle between actions. It reads the
 * delay from `config.expose`, so a run is either fast (default, `0`) or paced.
 *
 * Enable it per run:
 *
 *     npm run test:e2e:slow                             # 400 ms before each step
 *     npm run test:e2e:slow -- 1200                     # custom delay in ms
 *     CYPRESS_SLOW_MODE_MS=800 npx cypress run --browser chrome --headed
 *
 * Why not wrap the commands globally instead?
 *
 * `Cypress.Commands.overwrite()` looks like the natural hook, but wrapping a
 * command that Cypress invokes *internally* breaks the run: `type()` calls
 * `clear()` on Keycloak's prefilled form, and inside that nested context any
 * `cy.*` call is rejected with "returned a promise from a command while also
 * invoking one or more cy commands in that promise". Wrapping `click` fails the
 * other way — a click that navigates never resolves inside the wrapper and dies
 * with `cy.then() timed out`. An explicit, opt-in step avoids both traps and
 * keeps the pacing visible in the spec where it matters.
 *
 * The delay is read from `config.expose` (NOT `Cypress.env()`, which was removed
 * in Cypress 16) because it must be available synchronously.
 */

const DEFAULT_DELAY_MS = 400;

const resolveDelay = () => {
    const configured = Cypress.expose().slowMode;

    if (configured === undefined || configured === null || configured === false) {
        return 0;
    }

    const parsed = Number(configured);

    return Number.isFinite(parsed) && parsed > 0 ? parsed : 0;
};

const delay = resolveDelay();

Cypress.Commands.add('pauseForHumans', (options = {}) => {
    if (delay <= 0) {
        return cy.wrap(null, { log: false });
    }

    const label = options.before ? `⏸ ${options.before}` : `⏸ ${delay} ms`;

    return cy.wait(delay, { log: false }).then(() => cy.log(label, { log: false }));
});

module.exports = { resolveDelay, DEFAULT_DELAY_MS, delay };
