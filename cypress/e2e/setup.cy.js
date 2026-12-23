/**
 * Setup — server management.
 *
 * A Jitsi server must exist and be available before any conference can be created:
 * `/room/new` otherwise renders "You have not added a server or no server was
 * assigned to you". This spec therefore runs by default — the conference and
 * repeater specs depend on at least one server being present.
 *
 * The server list lives in the `#settings` side modal, opened from the "Server"
 * button (`.btn-dashboard[title="Server"]`) in the dashboard profile bar; there is
 * no standalone `/server` index route.
 *
 * Each test creates a uniquely named server and asserts on that name, so servers
 * left behind by earlier runs never make a test pass or fail.
 *
 * NOTE: this writes real rows to the dev database. Removing them is a DDEV reset,
 * not part of this suite.
 */

const uniqueServerName = () => `E2E Server ${Date.now()}`;

const fillServerForm = (name) => {
    cy.get('#server_serverName').clear().type(name);
    cy.get('#server_url').clear().type('meet.e2e.local');
    cy.get('#server_appId').clear().type('e2e-app-id');
    cy.get('#server_appSecret').clear().type('e2e-app-secret-value', { log: false });
};

const openServerSettings = () => {
    cy.get('.btn-dashboard[title="Server"]').first().click({ force: true });
    cy.get('#settings').should('exist');
};

describe('Setup — server management', () => {
    beforeEach(() => {
        cy.login();
    });

    it('offers the create-server form', () => {
        cy.visit('/server/add');
        cy.pauseForHumans({ before: 'create Jitsi Meet server form' });

        cy.get('form[name="server"]').should('exist');
        cy.get('#server_serverName').should('exist');
        cy.get('#server_url').should('exist');
        cy.get('#server_appId').should('exist');
        cy.get('#server_appSecret').should('exist').and('have.attr', 'type', 'password');
        cy.get('#server_submit').should('exist');
    });

    it('offers a LiveKit toggle and the LiveKit-only fields', () => {
        cy.visit('/server/add');

        cy.get('#server_liveKitServer').should('exist');
        cy.get('#server_livekitMiddlewareUrl, #server_livekitBackgroundImages').should('exist');
    });

    it('lists the servers from the dashboard settings modal', () => {
        openServerSettings();
        cy.pauseForHumans({ before: 'server settings modal' });

        cy.get('#settings').should('contain.text', 'Jitsi Meet server settings');
        cy.get('#settings').find('a[href*="/server/add"]').should('contain.text', 'Add your server');
    });

    it('creates a server and shows it in the settings modal afterwards', () => {
        const name = uniqueServerName();

        cy.visit('/server/add');
        fillServerForm(name);
        cy.pauseForHumans({ before: 'submitting the server form' });
        cy.get('#server_submit').click({ force: true });

        cy.location('pathname', { timeout: 30000 }).should('eq', '/room/dashboard');
        cy.contains('500 Internal Server Error').should('not.exist');

        // Proof of persistence: the new server appears in the server list, with the
        // edit/delete affordances that only exist for stored servers.
        openServerSettings();
        cy.get('#settings').should('contain.text', name);
        cy.get('#settings').find('a[href*="/server/delete"]').should('have.length.at.least', 1);
    });

    it('does not leave the form when the required server URL is empty', () => {
        cy.visit('/server/add');

        cy.get('#server_serverName').clear().type(uniqueServerName());
        cy.get('#server_url').clear(); // required, deliberately empty
        cy.get('#server_appId').clear().type('e2e-app-id');
        cy.get('#server_appSecret').clear().type('e2e-app-secret-value', { log: false });
        cy.get('#server_submit').click({ force: true });

        // Native HTML5 required-validation blocks the submit, so the visitor stays
        // on the form instead of reaching the dashboard.
        cy.location('pathname', { timeout: 10000 }).should('not.eq', '/room/dashboard');
    });
});
