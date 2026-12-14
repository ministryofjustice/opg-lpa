import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';
import { newPassword, openEmailAndVisitLink } from '../../support/reset_link';
import { repairA11yCheckedPagesAfterOrigin } from '../../support/a11y_checked_pages';
import {
  checkSignedIn,
  enterMyAddressManually,
  enterMyDetails,
  saveMyDetails,
  sayIMakeLpasFor,
  sayWhetherIHaveAnAccount,
  sayWhetherIKeepMyLpas,
} from '../../support/onboarding';

export function oneLoginMockUrl() {
  return Cypress.env('oneLoginMockUrl') || 'http://localhost:4549';
}

Then(`I am returned to the appropriate page shown after a password reset`, () => {
  cy.url().should('eq', Cypress.config().baseUrl + '/home');
  cy.OPGCheckA11y();
});

When(`I go to delete my account`, () => {
  cy.get('a[href="/user/delete"]').click();
});

Then(`I am told what deleting my account as the last shared space member does`, () => {
  cy.contains(
    'Deleting your account will permanently remove your LPAs and personal details from this service.',
  ).should('be.visible');
});

When(`I confirm deleting my account`, () => {
  cy.get('[data-cy="save"]').click();
});


function checkOnMockOneLoginPage() {
  cy.url().should('include', new URL(oneLoginMockUrl()).host);
  cy.contains('Continue').should('be.visible');
}

function continueThroughMockOneLogin() {
  cy.url().should('include', oneLoginMockUrl());
  cy.origin(oneLoginMockUrl(), () => {
    cy.contains('button', 'Continue').click();
    cy.wrap(null);
  });

  cy.location('origin').should('eq', new URL(Cypress.config('baseUrl')).origin);

  repairA11yCheckedPagesAfterOrigin();
}

// Runs in every environment with One Login enabled, so dev and preprod check the start of sign in
// without needing the mock. One Login expects a GET redirect to its /authorize endpoint.
Then(`starting One Login sign in redirects to the authorize endpoint`, () => {
  cy.request({ url: '/auth/onelogin', followRedirect: false }).then(
    (response) => {
      expect(response.status).to.eq(302);

      const authorizeUrl = new URL(response.redirectedToUrl);
      const params = authorizeUrl.searchParams;
      expect(authorizeUrl.pathname).to.match(/\/authorize$/);
      expect(params.get('response_type')).to.eq('code');
      expect(params.get('scope')).to.include('openid');
      expect(params.get('client_id')).to.not.be.empty;

      // The other parameters travel inside the signed request object (JAR)
      const payload = params.get('request').split('.')[1];
      const claims = JSON.parse(
        atob(payload.replace(/-/g, '+').replace(/_/g, '/')),
      );
      expect(claims.state).to.not.be.empty;
      expect(claims.nonce).to.not.be.empty;
      expect(claims.redirect_uri).to.match(/\/auth\/redirect$/);
      expect(claims.code_challenge).to.not.be.empty;
      expect(claims.code_challenge_method).to.eq('S256');
    },
  );
});

Then(`I am on the mock One Login page`, checkOnMockOneLoginPage);

Then(`I continue through mock One Login`, continueThroughMockOneLogin);

When(`I sign in through mock One Login with a new Make account`, () => {
  cy.get('[data-cy="onelogin-signin-button"]').click();
  checkOnMockOneLoginPage();
  continueThroughMockOneLogin();
  sayIMakeLpasFor('myself, family or friends');
  sayWhetherIHaveAnAccount('No, I am new to this service');
  cy.url().should('eq', Cypress.config().baseUrl + '/your-details');
  enterMyDetails();
  enterMyAddressManually();
  saveMyDetails();
  checkSignedIn();
});

function continueThroughMockOneLoginAs(email) {
  cy.origin(oneLoginMockUrl(), { args: { email } }, ({ email }) => {
    cy.get('input[name="subject"][value="email"]').check();
    cy.get('#f-email').clear().type(email)
    cy.contains('Continue').click();
  });

  repairA11yCheckedPagesAfterOrigin();
}

// Calls to /session-state on dashboard load were sometimes causing a stale cookie to be sent
// before the new one was created. This intercepts and holds for the cookie to be made to stop
// flaky tests.
function holdFirstSessionStatePoll() {
  let delayed = false;
  cy.intercept('GET', '/session-state', () => {
    if (delayed) return;
    delayed = true;
    return new Promise((resolve) => setTimeout(resolve, 1500));
  });
}

// Accounts for random 503s we occasionally see on mock GOL
function tryContinueThroughMockOneLoginAs(email) {
  return cy.origin(oneLoginMockUrl(), { args: { email } }, ({ email }) => {
    cy.get('body').then(($body) => {
      if ($body.find('input[name="subject"][value="email"]').length === 0) {
        return cy.wrap(false);
      }
      cy.get('input[name="subject"][value="email"]').check();
      cy.get('#f-email').clear().type(email);
      cy.contains('Continue').click();
      return cy.wrap(true);
    });
  }).then((submitted) => {
    repairA11yCheckedPagesAfterOrigin();
    return cy.wrap(submitted);
  });
}

function signInAsFixtureUser({ startFromHome }, attemptsLeft = 3) {
  cy.get('@fixtureUser').then(({ email }) => {
    holdFirstSessionStatePoll();

    if (!startFromHome) {
      continueThroughMockOneLoginAs(email);
      return;
    }

    cy.visit('/home');
    cy.contains('Continue').click();
    tryContinueThroughMockOneLoginAs(email).then((submitted) => {
      if (!submitted) {
        expect(attemptsLeft, 'mock One Login sign in attempts left').to.be.greaterThan(0);
        cy.wait(3000);
        signInAsFixtureUser({ startFromHome }, attemptsLeft - 1);
        return;
      }

      cy.location('origin').should('eq', new URL(Cypress.config('baseUrl')).origin);
      cy.location('pathname').should('not.match', /^\/auth\//);
    });
  });
}

When(/I log in through Onelogin as the newly created fixture user/, () => {
  signInAsFixtureUser({ startFromHome: true });
});

When(`I continue through mock One Login as the newly created fixture user`, () => {
  signInAsFixtureUser({ startFromHome: false });
});

Given(`the newly created fixture user has linked their Make account to One Login`, () => {
  cy.get('@fixtureUser').then(({ email, password }) => {
    cy.visit('/home');
    cy.contains('Continue').click();
    continueThroughMockOneLoginAs(email);
    sayIMakeLpasFor('myself, family or friends');
    sayWhetherIHaveAnAccount('Yes, I already have an account');
    sayWhetherIKeepMyLpas('Yes');
    fillCredentialsAndSubmit(email, password);
    // A shared space member's dashboard redirects to the shared space dashboard
    cy.location('pathname').should('match', /^\/(user|shared-space)\/dashboard$/);
  });
});

When(/I log in through Onelogin as a random user/, () => {
  cy.visit('/home')
  cy.contains('Continue').click();

  cy.origin(oneLoginMockUrl(), () => {
    cy.contains('Continue').click();
  });

  repairA11yCheckedPagesAfterOrigin();
});

When(`I sign in through mock One Login to keep my existing Make account`, () => {
  cy.get('[data-cy="onelogin-signin-button"]').click();
  checkOnMockOneLoginPage();
  continueThroughMockOneLogin();
  sayIMakeLpasFor('myself, family or friends');
  sayWhetherIHaveAnAccount('Yes, I already have an account');
  sayWhetherIKeepMyLpas('Yes');
});

Then(
  `One Login returns a {string} error`,
  (errorType) => {
    cy.visit('/auth/redirect?error=' + errorType, { failOnStatusCode: false });
  },
);

Then(
  `I can return to sign in`,
  () => {
    cy.contains('a', 'Return to sign in').should('have.attr', 'href', '/home');
  },
);

Then(
  `I can contact One Login support`,
  () => {
    cy.contains('a', 'GOV.UK One Login').should('have.attr', 'href', 'https://home.account.gov.uk/contact-gov-uk-one-login');
  },
);

Then(`I am signed in with my new Make account`, checkSignedIn);

Then(`I am signed in to Make`, checkSignedIn);

const TIMEOUT_PAGE = '/home/timeout';

function mockOneLoginLogoutPattern() {
  return oneLoginMockUrl() + '/logout*';
}

function expectOneLoginLogout(navigate, postLogoutRedirectUri) {
  cy.intercept('GET', mockOneLoginLogoutPattern()).as('oneLoginLogout');

  navigate();

  cy.wait('@oneLoginLogout')
    .its('request.url')
    .should((url) => {
      const params = new URL(url).searchParams;
      expect(params.get('id_token_hint')).to.not.be.empty;
      expect(params.get('post_logout_redirect_uri')).to.eq(
        postLogoutRedirectUri,
      );
    });
}

Then(`I sign out and am signed out of One Login`, () => {
  expectOneLoginLogout(
    () => cy.get('[data-cy=sign-out]').click(),
    Cypress.config().postLogoutUrl,
  );
});

function expectNoOneLoginLogout(navigate, expectedUrl) {
  cy.intercept('GET', mockOneLoginLogoutPattern()).as('oneLoginLogout');

  navigate();

  cy.url().should('eq', expectedUrl);
  cy.get('@oneLoginLogout.all').should('have.length', 0);
}

function returnTo(path) {
  return () => cy.window().then((win) => win.location.assign(path));
}

Then(
  `I return to {string} after timing out and am signed out of One Login`,
  (path) => {
    expectOneLoginLogout(
      returnTo(path),
      Cypress.config().baseUrl + TIMEOUT_PAGE,
    );
  },
);

Then(`I sign out without going through One Login`, () => {
  expectNoOneLoginLogout(
    () => cy.get('[data-cy=sign-out]').click(),
    Cypress.config().postLogoutUrl,
  );
});

Then(
  `I return to {string} after timing out without going through One Login`,
  (path) => {
    expectNoOneLoginLogout(
      returnTo(path),
      Cypress.config().baseUrl + TIMEOUT_PAGE,
    );
  },
);

// Mimics the page's own jQuery calls (e.g. dashboard status polling) after a timeout: they
// must get the normal timeout redirect, leaving the ID token for the next page load.
Then(
  `a background request to {string} is sent to the timeout page, not One Login`,
  (path) => {
    cy.request({
      url: path,
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      followRedirect: false,
    }).then((response) => {
      expect(response.status).to.eq(302);
      expect(response.redirectedToUrl).to.eq(
        Cypress.config().baseUrl + TIMEOUT_PAGE,
      );
    });
  },
);

const ONELOGIN_LINK_ACCOUNTS = {
  'already linked': 'already_linked_email',
  'created through One Login': 'onelogin_created_email',
};

function oneLoginLinkEmail(account) {
  const envKey = ONELOGIN_LINK_ACCOUNTS[account];
  if (!envKey) {
    throw new Error(`Unknown One Login link account: ${account}`);
  }
  return Cypress.env(envKey);
}

When(`I create a new Make account`, () => {
  sayWhetherIHaveAnAccount('No, I am new to this service');
  cy.url().should('eq', Cypress.config().baseUrl + '/your-details');
  enterMyDetails();
  enterMyAddressManually();
  saveMyDetails();
});

function fillCredentialsAndSubmit(email, password) {
  cy.get('[data-cy=login-email]').clear().type(email);
  cy.get('[data-cy=login-password]').clear().type(password);
  cy.get('[data-cy=link-account-submit]').click();
}

When(`I link the newly created fixture users Make account`, () => {
  cy.get('@fixtureUser').then(({ email, password }) => {
    fillCredentialsAndSubmit(email, password);
  });
});

When(`I link the newly created fixture users Make account with my new password`, () => {
  cy.get('@fixtureUser').then(({ email }) => {
    fillCredentialsAndSubmit(email, newPassword());
  });
});

When(`I link the {string} test users Make account`, (name) => {
  fillCredentialsAndSubmit(Cypress.env(name + '-user'), Cypress.env(name + '-password'));
});

When(`I attempt to sign in to my existing Make account with the newly created fixture users incorrect password`, () => {
  cy.get('@fixtureUser').then(({ email }) => {
    fillCredentialsAndSubmit(email, 'this-is-the-wrong-password');
  });
});

Then(`I link the {string} Make account`, (account) => {
  cy.get('[data-cy=login-email]').clear().type(oneLoginLinkEmail(account));
  cy.get('[data-cy=login-password]').clear().type(Cypress.env('seeded_password'));
  cy.get('[data-cy=link-account-submit]').click();
});

Then(
  `I attempt to link the {string} Make account with an incorrect password`,
  (account) => {
    cy.get('[data-cy=login-email]').clear().type(oneLoginLinkEmail(account));
    cy.get('[data-cy=login-password]').clear().type('this-is-the-wrong-password');
    cy.get('[data-cy=link-account-submit]').click();
  },
);

Then(`I choose to reset my Make account password`, () => {
  cy.get('[data-cy=link-account-forgot-password]').click();
  cy.location('pathname').should('eq', '/link-account/reset-password');
});

Then(
  `I attempt to link a Make account already linked to another One Login`,
  () => {
    cy.get('[data-cy=login-email]')
      .clear()
      .type(Cypress.env('already_linked_email'));
    cy.get('[data-cy=login-password]').clear().type('any-password-here-123');
    cy.get('[data-cy=link-account-submit]').click();
  },
);

Then(`I am advised my account could not be linked`, () => {
  cy.get('[data-cy=cannot-link-heading]').should(
    'contain',
    'We could not complete your request to keep LPAs and account information',
  );
});

Then(`I choose to try again`, () => {
  cy.get('[data-cy=cannot-link-try-again]').click();
});

Then(`I choose to create a new account`, () => {
  cy.get('[data-cy=cannot-link-create-new-account]').click();
});

When(
  `I ask for a password reset link for the {string} account`,
  (account) => {
    const email = oneLoginLinkEmail(account);

    cy.visit('/forgot-password');
    cy.get('[data-cy=email]').clear().type(email);
    cy.get('[data-cy=email_confirm]').clear().type(email);
    cy.get('[data-cy=email-me-the-link]').click();
  },
);

When(`I use the password reset link for the {string} account`, (account) => {
  openEmailAndVisitLink('passwordreset', oneLoginLinkEmail(account));
});

// On the link-account page's own reset form, so the reset is asked for while onboarding.
When(`I ask for a password reset link for the newly created fixture user`, () => {
  cy.get('@fixtureUser').then(({ email }) => {
    cy.get('[data-cy=email]').clear().type(email);
    cy.get('[data-cy=email_confirm]').clear().type(email);
    cy.get('[data-cy=email-me-the-link]').click();
  });
});

When(`I use the password reset link for the newly created fixture user`, () => {
  cy.get('@fixtureUser').then(({ email }) => {
    openEmailAndVisitLink('passwordreset', email);
  });
});

function signInWithIncorrectPassword(email, attempts) {
  for (let attempt = 0; attempt < attempts; attempt += 1) {
    cy.visit('/login');
    cy.get('[data-cy=login-email]').clear().type(email);
    cy.get('[data-cy=login-password]').clear().type('this-is-the-wrong-password');
    cy.get('[data-cy=login-submit-button]').click();
  }
}

When(
  `I attempt to sign in {int} times with an incorrect password as the {string} account`,
  (attempts, account) => {
    signInWithIncorrectPassword(oneLoginLinkEmail(account), attempts);
  },
);

// Five failed attempts lock a password account (Authentication\Service::MAX_ALLOWED_LOGIN_ATTEMPTS),
// but only the next attempt is told so.
Given(`the newly created fixture user has locked their account`, () => {
  cy.get('@fixtureUser').then(({ email }) => {
    signInWithIncorrectPassword(email, 6);
    cy.contains('This user account has been locked').should('exist');
  });
});

// The mock cannot sign a logout token, so only a token we reject can be sent. One Login retries
// anything but a 200, so even a rejected token gets one.
Then(`a back-channel logout request with {string} is answered with a 200`, (description) => {
  const bodies = {
    'no logout token': {},
    'an invalid logout token': { logout_token: 'not-a-logout-token' },
  };

  cy.request({
    method: 'POST',
    url: '/auth/onelogin/backchannel-logout',
    form: true,
    body: bodies[description],
    failOnStatusCode: false,
  }).then((response) => {
    expect(response.status).to.eq(200);
    expect(response.headers['cache-control']).to.include('no-store');
  });
});

Then(`the JWKS endpoint publishes our signing key`, () => {
  cy.request('/.well-known/jwks.json').then((response) => {
    expect(response.status).to.eq(200);
    expect(response.body.keys).to.have.length.of.at.least(1);

    response.body.keys.forEach((key) => {
      expect(key.kty).to.eq('RSA');
      expect(key.use).to.eq('sig');
      expect(key.kid).to.not.be.empty;
      expect(key.n).to.not.be.empty;
      expect(key.e).to.not.be.empty;
      expect(key).to.not.have.property('d');
    });
  });
});

Then(`the {string} link goes to {string}`, (dataCy, href) => {
  cy.get(`[data-cy=${dataCy}]`).should('have.attr', 'href', href);
});

Then(`the service navigation has a sign-out link`, () => {
  cy.get('[data-cy=service-nav-list] [data-cy=sign-out]').should('be.visible');
});

// The GOV.UK One Login header carries the sign-out link, so the service navigation must not.
Then(`the service navigation has no sign-out link`, () => {
  cy.get('[data-cy=service-nav-list]').should('exist');
  cy.get('[data-cy=service-nav-list] [data-cy=sign-out]').should('not.exist');
});
