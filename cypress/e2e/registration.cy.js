/**
 * Registration through the real Keycloak registration page.
 *
 * ── KNOWN PRODUCT BUG: registration does not sign the new user in ─────────────
 *
 * These tests pin the CURRENT behaviour, which is buggy. `LoginControllerKeycloak
 * ::register()` hand-builds the Keycloak URL instead of delegating to the OAuth
 * client, so it never writes the OAuth2 `state` into the session — and no session
 * is started at all, so no `PHPSESSID` cookie is issued:
 *
 *     // src/Controller/LoginControllerKeycloak.php → register()
 *     $url = $keycloakUrl . '/realms/' . $keycloakRealm . '/protocol/.../registrations?client_id=' ...
 *     return $this->redirect($url);        // no state, no session write
 *
 * `index()` (`/login`) does it correctly via `$client->redirect(...)`, which calls
 * `$session->set('knpu.oauth2_client_state', ...)` (OAuth2Client::redirect()).
 *
 * Confirmed in `var/log/dev.log` on every attempt:
 *   `Authenticator failed … InvalidStateAuthenticationException: Invalid state`
 *   → `KeycloakAuthenticator::onAuthenticationFailure()` → redirect to `/`.
 *
 * The account IS created in Keycloak and the user IS created in the app (with
 * `keycloak_id` set) — the visitor is simply dumped on the logged-out homepage and
 * has to sign in separately afterwards.
 *
 * When the handler is fixed to write `state`/start a session, the two "KNOWN BUG"
 * tests below MUST be flipped to assert the intended behaviour (landing on
 * /room/dashboard). They are ordinary, non-skipped assertions on purpose, so a fix
 * surfaces as a failing test instead of passing silently.
 * See cypress/README.md → "Known bug: registration does not sign the user in".
 *
 * Each run uses a throwaway address (`jitsiadmin+e2e-<timestamp>@example.com`) so
 * repeated runs neither collide with an existing user nor depend on one. This
 * creates real rows in the dev DB and the imported Keycloak realm — that is the
 * point, since a registration test that never registers proves nothing.
 */

const uniqueEmail = () => `jitsiadmin+e2e-${Date.now()}@example.com`;
const STRONG_PASSWORD = 'EinSicheresPasswort1!';

describe('Registration', () => {
    it('sends the visitor from /register to the Keycloak registration page', () => {
        cy.visit('/register');
        cy.pauseForHumans({ before: 'Keycloak registration page' });

        cy.location('host').should('include', ':8443');
        cy.location('pathname').should('include', '/realms/jitsiadmin/protocol/openid-connect/registrations');
        cy.location('search').should('include', 'client_id=jitsiadmin');
        cy.location('search').should('include', 'response_type=code');
    });

    it('does not send an OAuth2 "state" — the root cause of the bug below', () => {
        cy.visit('/register');
        cy.get('#email', { timeout: 20000 }).should('be.visible');

        // Unlike /login, the Keycloak redirect for /register carries no `state=`.
        cy.location('search').should('not.contain', 'state=');

        // …and consequently the application never starts a session for the visitor.
        cy.getCookies().then((cookies) => {
            const names = cookies.map((cookie) => cookie.name);
            expect(names, 'no PHPSESSID cookie was issued').to.not.include('PHPSESSID');
        });
    });

    it('shows the registration form with all required fields', () => {
        cy.visit('/register');
        cy.pauseForHumans({ before: 'registration form fields' });

        cy.get('#email').should('be.visible');
        cy.get('#password').should('be.visible');
        cy.get('#password-confirm').should('be.visible');
        cy.get('#firstName').should('be.visible');
        cy.get('#lastName').should('be.visible');
        cy.get('input[type="submit"]').should('have.value', 'Register');
    });

    it('is reachable from the homepage Register button', () => {
        cy.visit('/');
        cy.pauseForHumans({ before: 'clicking Register on the homepage' });
        cy.get('nav.hp-nav').find('a.btn').contains('Register').click();

        cy.location('host').should('include', ':8443');
        cy.location('pathname').should('include', '/realms/jitsiadmin/protocol/openid-connect/registrations');
    });

    it('rejects a mismatched password confirmation', () => {
        cy.visit('/register');
        cy.get('#email', { timeout: 20000 }).should('be.visible');
        cy.get('#email').clear().type(uniqueEmail());
        cy.get('#password').clear().type(STRONG_PASSWORD, { log: false });
        cy.get('#password-confirm').clear().type('EtwasAnderes2!', { log: false });
        cy.get('#firstName').clear().type('E2E');
        cy.get('#lastName').clear().type('Mismatch');
        cy.pauseForHumans({ before: 'submitting mismatched passwords' });
        cy.get('input[type="submit"]').click();

        // Keycloak re-renders its form with a helper-text error instead of
        // creating the account, so the visitor never reaches the app callback.
        // The message span is `.kc-feedback-text.pf-m-error` (id
        // `input-error-password-confirm`) — NOT `#input-error` or `.pf-c-alert`.
        cy.get('.kc-feedback-text.pf-m-error', { timeout: 20000 })
            .should('be.visible')
            .and('contain.text', "Password confirmation doesn't match");

        // Still on the Keycloak registration page, still unauthenticated.
        cy.location('pathname').should('include', '/login-actions/registration');
        cy.location('pathname').should('not.eq', '/room/dashboard');
    });

    it('KNOWN BUG: creates the account but lands the visitor on the logged-out homepage', () => {
        cy.registerViaKeycloakForm(uniqueEmail());

        // Intended: /room/dashboard. Actual: the Invalid-state failure sends the
        // visitor back to the homepage. Flip this assertion when the bug is fixed.
        cy.location('pathname', { timeout: 30000 }).should('eq', '/');
        cy.pauseForHumans({ before: 'dumped on the logged-out homepage' });
        cy.contains('500 Internal Server Error').should('not.exist');
    });

    it('KNOWN BUG: that account can still sign in afterwards via /login', () => {
        const email = uniqueEmail();

        cy.registerViaKeycloakForm(email);
        cy.location('pathname', { timeout: 30000 }).should('eq', '/');

        // The account itself is valid — only the post-registration hand-over is
        // broken. That is what makes this a UX defect rather than a data one.
        cy.clearCookies();
        cy.visit('/login');
        cy.get('#kc-form-login', { timeout: 20000 }).should('be.visible');
        cy.fillKeycloakForm(email, STRONG_PASSWORD);

        cy.location('pathname', { timeout: 30000 }).should('eq', '/room/dashboard');
    });
});
