import { Then, When } from '@badeball/cypress-cucumber-preprocessor';
import { newPassword as resetPassword } from '../../support/reset_link';

var newPassword = resetPassword();

When(`I reveal the password I have typed`, () => {
  cy.get('.js-showHidePassword').should('be.visible').click();
});

Then(`the password I typed is shown as plain text`, () => {
  cy.get('[data-cy=password]').should('have.attr', 'type', 'text');
});

Then(`I am not asked to confirm the password`, () => {
  cy.get('[data-cy=password_confirm]').should('not.be.visible');
  cy.get('#js-skipConfirmPassword').should('have.value', '1');
});

When('I populate email fields with standard test user address', () => {
  cy.get('[data-cy=email]').type(Cypress.env('email'));
  cy.get('[data-cy=email_confirm]').type(Cypress.env('email'));
  cy.get('[data-cy=email-me-the-link]').click();
  cy.OPGCheckA11y();
});

When('I populate email fields with {string} user address', (name) => {
  const email = Cypress.env(name + '-user');
  cy.get('[data-cy=email]').type(email);
  cy.get('[data-cy=email_confirm]').type(email);
  cy.get('[data-cy=email-me-the-link]').click();
  cy.OPGCheckA11y();
});

When('I choose a new password', () => {
  cy.get('[data-cy=password]').type(newPassword);
  cy.get('[data-cy=password_confirm]').type(newPassword);
  cy.get('[data-cy=reset-my-password]').click();
  cy.OPGCheckA11y();
});

When(
  'I try to change password with a mismatch on forgotten password link',
  () => {
    cy.get('[data-cy=password]').clear().type('mismatchedpassword2345');
    cy.get('[data-cy=password_confirm]').clear().type('mismatchedpassword1234');
    cy.get('[data-cy=reset-my-password]').click();
    cy.OPGCheckA11y();
  },
);

When('I log in with new password', () => {
  cy.get('[data-cy=login-email]').clear().type(Cypress.env('email'));
  cy.get('[data-cy=login-password]').clear().type(newPassword);
  cy.get('[data-cy=login-submit-button]').click();
  cy.OPGCheckA11y();
});

When('I log in as {string} with new password', (name) => {
  cy.get('[data-cy=login-email]')
    .clear()
    .type(Cypress.env(name + '-user'));
  cy.get('[data-cy=login-password]').clear().type(newPassword);
  cy.get('[data-cy=login-submit-button]').click();
  cy.OPGCheckA11y();
});
