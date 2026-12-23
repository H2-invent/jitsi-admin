# End-to-end tests (Cypress)

Browser tests for the running application. They drive the real stack — the
Symfony app **and** the Keycloak identity provider from the DDEV addon — so
DDEV must be up and the app must be reachable at
`https://jitsi-admin.ddev.site`.

## Running

**Watching the tests needs a host-side run** (the container has no display):

```bash
ddev start                                    # app + Keycloak must be up
npm install && npx cypress install            # once, on the host

npm run test:e2e:ui                           # interactive runner (best for development)
npm run test:e2e:slow                         # full suite, visible + slow motion
npm run test:e2e:watch                        # full suite, visible, full speed
```

**Headless runs stay in the container** (for automation/CI):

```bash
ddev exec npm run test:e2e                    # all specs, fast, no window
ddev exec npx cypress run --spec cypress/e2e/homepage.cy.js
```

Specs live in `cypress/e2e/**/*.cy.js`; the base URL and runner options are in
`cypress.config.js`.

## Slow mode

`npm run test:e2e:slow` paces the visible run so you can follow what happens
(false by default, so verification runs are fast). The delay is configurable:

```bash
npm run test:e2e:slow                          # 800 ms before each step
npm run test:e2e:slow -- 1500                  # custom delay in ms
CYPRESS_SLOW_MODE_MS=2000 npx cypress run --browser chrome --headed
```

Specs mark the interesting moments with `cy.pauseForHumans({ before: '…' })`;
when the delay is 0 the step is a no-op. It is a hand-rolled helper because
Cypress has no built-in slow-down switch, and wrapping commands globally breaks:
`Cypress.Commands.overwrite('type', …)` breaks because `type()` calls `clear()`
internally, and wrapping `click` hangs on any click that navigates. See the
comments in `cypress/support/slowDown.js`.

## Structure

| File | Covers |
|---|---|
| `cypress/e2e/homepage.cy.js` | public English homepage: rendering, branding, language switch, Login/Register entry points |
| `cypress/e2e/login.cy.js` | unauthenticated redirect, Keycloak sign-in page, successful login, rejected password |
| `cypress/e2e/registration.cy.js` | Keycloak registration form, validation, and the **known bug** where registration does not sign the user in |
| `cypress/e2e/dashboard.cy.js` | authenticated `/room/dashboard`: app shell, profile bar, conference tabs, Schedule entry point, auth guard |
| `cypress/e2e/setup.cy.js` | server management (`/server/add`), the server list in the settings modal, and the required-field guard |
| `cypress/e2e/conference.cy.js` | conference creation (dated, permanent, with invitees), validation, card actions, delete/cancel, edit, clone, series form |
| `cypress/e2e/series.cy.js` | repeating-conference **creation**: daily cadence, prototype cloning, the required repetition count, the configured maximum, all six cadences |
| `cypress/e2e/participants.cy.js` | inviting participants by bulk e-mail, the resulting attendee list, and the **known bug** on an empty submit |
| `cypress/e2e/addressbook.cy.js` | address book modal: tabs, new-contact entry point and form, online/favourites filters |
| `cypress/e2e/profile.cy.js` | profile panel: account identity, settings sections, second email (save + rejection), away toggle |

Shared commands live in `cypress/support/commands.js`; slow mode in
`cypress/support/slowDown.js`.

## Order matters: `setup.cy.js` runs first

`conference.cy.js` needs at least one Jitsi server present, because `/room/new`
otherwise renders *"You have not added a server or no server was assigned to you"*.
The dev database ships with **no servers**, so `setup.cy.js` creates them through
the real `/server/add` form. Cypress runs specs alphabetically, which puts
`setup.cy.js` after `registration.cy.js` but before nothing that needs it — so if
you run `conference.cy.js` alone on a fresh database, seed a server first:

```bash
ddev exec npx cypress run --spec 'cypress/e2e/{setup,conference}.cy.js'
```

The conference tests are individually unique-named and repeatable; only the server
prerequisite has this ordering dependency.

## Known bug: an empty bulk invitation returns HTTP 500

**Status:** present on this branch, documented here, deliberately NOT fixed (the
suite pins the current behaviour instead — see the `KNOWN BUG:` test in
`cypress/e2e/participants.cy.js`).

### Symptom

On a conference's participant page, opening the bulk-invite panel and pressing
**"Send invitation email"** without entering an address yields an **HTTP 500**
with the Symfony exception page instead of a validation message.

### Cause

The field is optional in the form but mandatory in the service it feeds:

```php
// src/Form/Type/NewMemberType.php
->add('member', TextareaType::class, ['required' => false, ...])
```

```php
// src/Controller/ParticipantController.php:79-82
if ($form->isSubmitted() && $form->isValid()) {
    $newMembers = $form->getData();
    $falseEmail = array_merge(
        $roomAddService->createParticipants($newMembers['member'], $room, $this->getUser()),
    );
```

```php
// src/Service/RoomAddService.php:35
public function createParticipants(string $input, Rooms $room, ?User $inviter = null): array
```

Because `required => false`, the empty submit passes `isValid()`, so
`$newMembers['member']` is `null` and is handed to a non-nullable `string`
parameter:

```
TypeError: App\Service\RoomAddService::createParticipants():
Argument #1 ($input) must be of type string, null given
called in src/Controller/ParticipantController.php on line 81
```

### Possible fix

Make `member` required (`'required' => true`) so Symfony reports a validation
error, or guard in the controller with `?? ''` / an early return. Either is a
one-line change, but it is a behaviour change outside the scope of the test work,
so it is reported rather than applied.

## Known bug: registration does not sign the user in

**Status:** present on this branch, documented here, deliberately NOT fixed (the
suite pins the current behaviour instead).

### Symptom

A visitor registers successfully, but instead of landing on the dashboard they are
dumped on the **logged-out homepage** and must sign in separately afterwards.

### Cause

`LoginControllerKeycloak::register()` hand-builds the Keycloak URL instead of
delegating to the OAuth2 client, so it never generates an OAuth2 `state` and never
writes one into the session — and because nothing reads or writes the session, no
`PHPSESSID` cookie is issued at all:

```php
// src/Controller/LoginControllerKeycloak.php → register()
$url = $keycloakUrl . '/realms/' . $keycloakRealm . '/protocol/.../registrations?client_id=' ...
return $this->redirect($url);        // no state, no session write
```

Compare `index()` (`/login`), which does it correctly:

```php
return $clientRegistry->getClient('keycloak_main')->redirect(['email', 'openid', 'profile'], $options);
```

`KnpU\OAuth2ClientBundle\Client\OAuth2Client::redirect()` calls
`$session->set('knpu.oauth2_client_state', $provider->getState())`. The callback
then validates `state` in `getAccessToken()`. `/register` skips both halves.

### Evidence

Measured side by side — the two redirects differ exactly where it matters:

| | `state` in redirect | `PHPSESSID` issued | Result |
|---|---|---|---|
| `/login` | `state=70ff1dbb…` | yes | dashboard ✅ |
| `/register` | **absent** | **no** | `Invalid state` → `/` ❌ |

`var/log/dev.log` on every registration attempt:

```
security.INFO: Authenticator failed. {"exception":"...InvalidStateAuthenticationException: Invalid state"}
app.ERROR: Invalid state
```

The account itself is created correctly in both Keycloak and the app (the
`fos_user` row is written with `keycloak_id` set), which is why the user can log in
successfully immediately afterwards. Purely the post-registration hand-over is
broken — a UX defect, not a data defect.

### What the tests do about it

Two tests are named `KNOWN BUG:` and **assert the buggy behaviour** (`/` instead of
`/room/dashboard`). They are ordinary, non-skipped assertions on purpose: when
someone fixes the controller, these tests fail loudly and the expected value gets
flipped. A third test asserts the root cause directly — that the `/register`
redirect carries no `state=` and no `PHPSESSID` cookie is set.

**When fixing this:** flip the two `KNOWN BUG` tests to expect `/room/dashboard`
and delete the root-cause test (or invert it into a regression test asserting
`state` IS present).

## Layout assertions and the 0×0 viewport

`dashboard.cy.js` asserts existence, attributes, text and CSS classes rather than
`be.visible()`, because the browser can be handed a **0×0 viewport** in some
environments — measured in the DDEV container and in this project's sandbox:

```
innerWidth=0 innerHeight=0
#profilLine rect: w=0 h=0, offsetParent=null
```

With no surface, *no* element can ever satisfy `be.visible()`, so visibility
assertions fail for reasons that have nothing to do with the application. Note
`cy.viewport()` cannot repair this (`after cy.viewport: innerWidth=0`).

On a normal desktop the same spec would pass with visibility assertions. If you run
this suite locally and want that stronger check, swap `should('exist')` for
`should('be.visible')` — but keep the attribute/class assertions, which are the
real contract.

## Driving the JS-driven UI (measured, not guessed)

These are the mechanics that cost the most time; all were established by running
against the app, and each one silently produces a passing-looking test when wrong.

- **The conference form is a modal, not a page.** `#createNewConference` opens
  `#newRoomMOdal`; the real form is `#newRoom_form` (`POST /room/new`) and
  `#saveRoom` submits it over AJAX, answering
  `{error: false, redirectUrl: …}` or `{error: true, messages: […]}` (rendered as
  `.formError`).
- **`#room_start` is a flatpickr widget.** Typing `MM/DD/YYYY hh:mm` is rejected by
  Cypress (it wants the native format for a `datetime` input) and assigning `.value`
  is reverted by the widget. `invoke('val', '2027-01-15T10:00').trigger('change')`
  is what sticks.
- **A permanent conference still validates the start field.**
  `#room_persistantRoom` only *hides* the start section; `#room_start` keeps
  `required="required"`, so leaving it empty makes the browser silently swallow the
  submit — the form reads valid but **no request is ever sent**. Set the start
  value *before* ticking the checkbox, because afterwards the widget has hidden the
  input and `trigger()` fails with "element is not visible".
- **Ticking that checkbox races the submit.** It runs `initMoreSettings()`, which
  hides the section and re-renders the tag wrapper; submitting immediately means the
  `#saveRoom` click is swallowed. A short settle wait fixes it — proven by running
  the identical flow with and without it (passes / fails).
- **Card actions are behind a dropdown.** The toggle is `[data-mdb-dropdown-init]`
  (labelled "Options"). Clicking an anchor inside it does not navigate reliably, so
  the tests read the href and `cy.visit()` it.
- **Destructive card actions are confirmed.** They are `<a class="confirmHref">`
  links guarded by a SweetAlert dialog — the click alone does nothing until
  `.swal2-confirm` is pressed (`.swal2-cancel` dismisses it).
- **`/room/clone/{id}` is a form, not an action.** It renders the creation form
  pre-filled from the source conference ("Clone conference"); it does not create the
  copy by itself.
- **Everything in the profile panel needs `{ force: true }`** for
  `clear()`/`type()`, for the 0×0-viewport reason documented above.

## Things to know

- **Login is Keycloak, not a local form.** Every sign-in is an OAuth2
  authorization-code redirect. `cy.login()` therefore fills the Keycloak form;
  it does not use `cy.origin()`, because the redirect puts the top frame on the
  Keycloak origin already.
- **Credentials** default to the DDEV Keycloak addon's documented user
  (`jitsi@admin.de` / `jitsiadmin`) via `cypress.env.json`, which is safe
  because it is a local development realm. Override with
  `CYPRESS_keycloakUser` / `CYPRESS_keycloakPassword`.
- **Registration DOES create accounts.** `jitsiadmin-realm.json` ships with
  `registrationAllowed = true`, and the registration tests really do register
  (throwaway `jitsiadmin+e2e-<timestamp>@example.com` addresses). This writes rows
  to the dev database and the imported Keycloak realm; cleaning them up is a DDEV
  reset, not part of this suite. (An earlier revision of this README wrongly
  claimed registration was disabled.)
- **Keycloak form selectors differ between the two flows.** Sign-in uses
  `#username`/`#password`/`#kc-login`; registration uses `#email`/`#password`/
  `#password-confirm`/`#firstName`/`#lastName` and a generic
  `input[type="submit"]`. Validation errors are `.kc-feedback-text.pf-m-error`
  (e.g. id `input-error-password-confirm`) — **not** `#input-error` or
  `.pf-c-alert`.
- **The dashboard does not assert room counts.** Its content depends on the
  fixtures in the database and on the wall clock (rooms age into "today"/"past"),
  so counting cards would fail for reasons unrelated to the code. The
  `jitsi@admin.de` dev user owns no conferences, so the empty states are what gets
  asserted.
- **Self-signed certificates** are accepted via `chromeWebSecurity: false` and
  `NODE_TLS_REJECT_UNAUTHORIZED=0` in `cypress.config.js` (local DDEV only).
- **Xvfb is required** for Cypress's bundled Electron browser. It is installed
  into the web container by `.ddev/web-build/Dockerfile`, so after changing
  that file run `ddev restart`.
