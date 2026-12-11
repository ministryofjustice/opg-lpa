import { Then } from '@badeball/cypress-cucumber-preprocessor';

const TOGGLE = '[data-cy="service-nav-toggle"]';
const LIST = '[data-cy="service-nav-list"]';

// should('not.be.disabled') is here because it looks like cypress may choke trying to click a button that has
// been temporarily disabled while the page is loading. This may need ultimately to be done for more or even all steps here

Then(`I click {string}`, (clickable) => {
  const selector = `[data-cy="${clickable}"]`;
  openServiceNavIfHidden(selector);
  cy.get(selector).should('not.be.disabled').click();
});

Then(`I click occurrence {int} of {string}`, (number, clickable) => {
  cy.get('[data-cy=' + clickable + ']')
    .eq(number)
    .click();
});

Then(`I click the last occurrence of {string}`, (clickable) => {
  cy.get('[data-cy=' + clickable + ']')
    .eq(-1)
    .click();
});

Then(`I force click {string}`, (clickable) => {
  cy.get('[data-cy=' + clickable + ']').click({ force: true });
});

Then(`I click element marked {string}`, (text) => {
  cy.contains(text).click();
});

Then(`I click link {string}`, (text) => {
  cy.contains("a", text).click();
});

Then(`I click button {string}`, (text) => {
  cy.contains("button", text).click();
});

Then(`I click {string} for LPA ID {int}`, (clickable, LpaId) => {
  cy.get('[data-cy=lpa-' + LpaId + ']')
    .find('[data-cy=' + clickable + ']')
    .click();
  cy.OPGCheckA11y();
});

// this step exists because newly signed-up user goes straight to type page whereas existing user may get taken to dashboard
Then(`If I am on dashboard I click to create lpa`, () => {
  // Wait for the previous step's navigation to land on one of the two pages first: read
  // straight away, the URL can still be the form that was just submitted, skipping the click.
  cy.url()
    .should('match', /\/(user\/dashboard|lpa\/type)/)
    .then((urlStr) => {
      if (urlStr.includes('dashboard')) {
        cy.get('[data-cy=createnewlpa]').click();
        // Let the navigation finish first: the accessibility check audits the current page,
        // and never completes if that page is replaced part-way through.
        cy.url().should('include', '/lpa/type');
        cy.OPGCheckA11y();
      }
    });
});

Then('I click continue on the dashboard for the test fixture lpa', () => {
  cy.get('@lpaId').then((lpaId) => {
    cy.get('[data-cy="view-or-continue-lpa-' + lpaId + '"]').click();
  });
});

Then('I click the "Reuse LPA details" link for the test fixture lpa', () => {
  cy.get('@lpaId').then((lpaId) => {
    const selector = 'a[href*="/user/dashboard/create/' + lpaId + '"]';
    cy.get(selector).click();
  });
});

function openServiceNavIfHidden(targetSelector) {
  cy.get('body').then(($body) => {
    const $target = $body.find(targetSelector);
    if (!$target.length) {
      return;
    }
    const $list = $target.closest(LIST);
    if (
      $list.length &&
      ($list.is(':hidden') || $list.attr(':hidden') !== undefined)
    ) {
      cy.get(TOGGLE).click().should('have.attr', 'aria-expanded', 'true');
      cy.get(LIST).should('exist').and('not.have.attr', 'hidden');
    }
  });
}
