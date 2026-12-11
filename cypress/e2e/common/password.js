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
