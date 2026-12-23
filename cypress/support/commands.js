/**
 * Shared Cypress commands.
 *
 * The application authenticates exclusively through Keycloak (OAuth2 redirect),
 * so `cy.login()` drives the real identity provider instead of a local login form.
 *
 * `cy.origin()` is deliberately NOT used: the application redirects the top frame
 * to Keycloak, so Cypress is already on the Keycloak origin and the sign-in form
 * can be filled in directly.
 *
 * Credentials default to the DDEV Keycloak addon's documented user and can be
 * overridden in `cypress.env.json` or via CYPRESS_* environment variables.
 */

Cypress.Commands.add('fillKeycloakForm', (username, password) => {
    cy.get('#username').clear().type(username);
    cy.pauseForHumans({ before: 'username typed' });
    cy.get('#password').clear().type(password, { log: false });
    cy.pauseForHumans({ before: 'submitting the sign-in form' });
    cy.get('#kc-login').click();
});

/**
 * Fills and submits the Keycloak *registration* form (`/register` hand-over).
 *
 * Note the field names differ from the sign-in form: `#email`/`#firstName`/
 * `#lastName` plus a `#password-confirm` field, and the submit is an
 * `<input type="submit">`, not `#kc-login`.
 *
 * It deliberately does NOT assert where the visitor ends up — the product's
 * post-registration hand-over is currently broken (see the registration spec
 * header and cypress/README.md), so each caller states its own expectation.
 */
Cypress.Commands.add('registerViaKeycloakForm', (email, password = 'EinSicheresPasswort1!') => {
    cy.visit('/register');
    cy.get('#email', { timeout: 20000 }).should('be.visible');
    cy.get('#email').clear().type(email);
    cy.pauseForHumans({ before: 'registration email typed' });
    cy.get('#password').clear().type(password, { log: false });
    cy.get('#password-confirm').clear().type(password, { log: false });
    cy.get('#firstName').clear().type('E2E');
    cy.get('#lastName').clear().type('Registrierung');
    cy.pauseForHumans({ before: 'submitting the registration form' });
    cy.get('input[type="submit"]').click();
});

Cypress.Commands.add('login', (username, password) => {
    cy.env(['keycloakUser', 'keycloakPassword']).then((env) => {
        const user = username || env.keycloakUser || 'jitsi@admin.de';
        const secret = password || env.keycloakPassword || 'jitsiadmin';

        cy.visit('/login');
        cy.get('#kc-form-login', { timeout: 20000 }).should('be.visible');
        cy.pauseForHumans({ before: 'Keycloak sign-in form' });
        cy.fillKeycloakForm(user, secret);
        cy.location('pathname', { timeout: 30000 }).should('eq', '/room/dashboard');
        cy.pauseForHumans({ before: 'dashboard reached' });
    });
});
