/**
 * Address book — contacts, favourites, groups and filters.
 *
 * The address book is a modal (`#modalAdressbookBody`) opened from the dashboard's
 * address-book button (`#toggleAdressbook`), not a standalone page. It has two
 * tabs: `#home-tab` "Address Book" and `#profile-tab` "Groups", with the "Neuer
 * Kontakt" (new contact) entry point at `/room/adressbook/new-contact`.
 *
 * Nothing here is asserted by room counts or by the number of existing contacts —
 * the dev database accumulates contacts across runs, so only structure, controls
 * and the effect of an explicit action are checked.
 */

const openAddressBook = () => {
    cy.get('#toggleAdressbook').click({ force: true });
    cy.get('#modalAdressbookBody', { timeout: 20000 }).should('exist');
};

describe('Address book', () => {
    beforeEach(() => {
        cy.login();
        cy.visit('/room/dashboard');
        cy.get('#toggleAdressbook', { timeout: 20000 }).should('exist');
    });

    it('opens from the dashboard and offers both tabs', () => {
        openAddressBook();
        cy.pauseForHumans({ before: 'address book modal' });

        cy.get('#home-tab').should('contain.text', 'Address Book');
        cy.get('#profile-tab').should('contain.text', 'Groups');
        cy.get('#adressbookModalTabContent').should('exist');
    });

    it('offers the new-contact entry point', () => {
        openAddressBook();

        cy.get('#modalAdressbookBody')
            .find('a[href*="/room/adressbook/new-contact"]')
            .should('exist')
            .and('contain.text', 'Neuer Kontakt');
    });

    it('opens the new-contact form', () => {
        openAddressBook();
        cy.get('#modalAdressbookBody').find('a[href*="/room/adressbook/new-contact"]').then(($a) => {
            cy.visit($a.attr('href'));
        });
        cy.pauseForHumans({ before: 'new contact form' });

        cy.location('pathname', { timeout: 20000 }).should('include', '/room/adressbook/new-contact');
        cy.get('form', { timeout: 20000 }).should('exist');
        cy.contains('500 Internal Server Error').should('not.exist');
    });

    it('exposes the online and favourites filters in the sidebar', () => {
        openAddressBook();

        // The sidebar carries a contact count and the two filter switches.
        cy.get('#addressbookFilterOnline').should('exist');
        cy.get('#addressbookFilterFavorit').should('exist');
        cy.get('#favorite-Container').should('exist');
        cy.contains('Favourites').should('exist');
    });

    it('documents the favourites empty state on the dashboard sidebar', () => {
        // The dashboard sidebar always renders the favourites block; with no
        // favourites it shows its help text. Which of the two appears depends on
        // the dev data, so both are accepted — the contract is that the block
        // resolves to one of them rather than staying blank.
        cy.get('#favorite-Container').should(($el) => {
            const text = $el.text().trim();
            expect(text.length, 'favourites block is not empty').to.be.greaterThan(0);
        });
    });

    it('does not create a contact when the form is submitted empty', () => {
        openAddressBook();
        cy.get('#modalAdressbookBody').find('a[href*="/room/adressbook/new-contact"]').then(($a) => {
            cy.visit($a.attr('href'));
        });

        cy.get('form', { timeout: 20000 }).should('exist');
        // Submitting without filling anything must not create a contact; the form
        // either shows validation errors or stays on the same page.
        cy.get('form').find('button[type="submit"], input[type="submit"]').first().click({ force: true });
        cy.pauseForHumans({ before: 'after submitting an empty contact form' });

        cy.location('pathname').should('include', '/room/adressbook/new-contact');
        cy.get('body').should('not.contain.text', '500 Internal Server Error');
    });
});
