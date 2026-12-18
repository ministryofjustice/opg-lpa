const {
  Then,
  After,
  Before, Given,
} = require('@badeball/cypress-cucumber-preprocessor');

const defaultDonor = {
  name: {"title": "Mrs", "first": "Nancy", "last": "Garrison"},
  otherNames: "",
  address: {
    address1: "Bank End Farm House",
    address2: "Undercliff Drive",
    address3: "Ventnor, Isle of Wight",
    postcode: "PO38 1UL",
  },
  dob: {"date": "1988-10-22T00:00:00.000000+0000"},
  email: {"address": "opglpademo+nancygarrison@gmail.com"},
  canSign: false,
}

const defaultFirstPrimaryAttorney = {
  name: {"title": "Mrs", "first": "Amy", "last": "Wheeler"},
  dob: {"date": "1988-10-22T00:00:00.000000+0000"},
  id: null,
  address: {
    address1: "Brickhill Cottage",
    address2: "Birch Cross",
    address3: "Marchington, Uttoxeter, Staffordshire",
    postcode: "ST14 8NX",
  },
  email: {"address": "opglpademo+amywheeler@gmail.com"},
  type: "human",
}

const defaultSecondPrimaryAttorney = {
  name: {"title": "Mr", "first": "David", "last": "Wheeler"},
  dob: {"date": "1972-03-12T00:00:00.000000+0000"},
  id: null,
  address: {
    address1: "Brickhill Cottage",
    address2: "Birch Cross",
    address3: "Marchington, Uttoxeter, Staffordshire",
    postcode: "ST14 8NX",
  },
  email: {"address": "opglpademo+davidwheeler@gmail.com"},
  type: "human",
}

// ready for further test migrations but not in use yet
// const defaultSecondPrimaryAttorneyTrustCorporation = {
//   name: "Standard Trust",
//   number: "678437685",
//   id: null,
//   address: {
//     address1: "1 Laburnum Place",
//     address2: "Sketty",
//     address3: "Swansea, Abertawe",
//     postcode: "SA2 8HT",
//   },
//   email: {"address": "opglpademo+trustcorp@gmail.com"},
//   type: "trust",
// }

const defaultFirstReplacementAttorney = {
  name: {"title": "Ms", "first": "Isobel", "last": "Ward"},
  dob: {"date": "1937-02-01T00:00:00.000000+0000"},
  id: null,
  address: {
    address1: "2 Westview",
    address2: "Staplehay",
    address3: "Trull, Taunton, Somerset",
    postcode: "TA3 7HF",
  },
  email: null,
  type: "human",
}

const defaultSecondReplacementAttorney = {
  name: {"title": "Mr", "first": "Ewan", "last": "Adams"},
  dob: {"date": "1972-03-12T00:00:00.000000+0000"},
  id: null,
  address: {
    address1: "2 Westview",
    address2: "Staplehay",
    address3: "Trull, Taunton, Somerset",
    postcode: "TA3 7HF",
  },
  email: null,
  type: "human",
}

const defaultCertificateProvider = {
  name: {"title": "Mr", "first": "Reece", "last": "Richards"},
  address: {
    address1: "11 Brookside",
    address2: "Cholsey",
    address3: "Wallingford, Oxfordshire",
    postcode: "OX10 9NN",
  },
}

const defaultPersonToNotify = {
  id: null,
  name: {"title": "Sir", "first": "Anthony", "last": "Webb"},
  address: {
    address1: "Brickhill Cottage",
    address2: "Birch Cross",
    address3: "Marchington, Uttoxeter, Staffordshire",
    postcode: "BS18 6PL",
  },
}

const defaultCorrespondent = {
  who: "donor",
  name: {"title": "Mrs", "first": "Nancy", "last": "Garrison"},
  company: null,
  address: {
    address1: "Bank End Farm House",
    address2: "Undercliff Drive",
    address3: "Ventnor, Isle of Wight",
    postcode: "PO38 1UL",
  },
  email: {"address": "opglpademo+nancygarrison@gmail.com"},
  phone: null,
  contactByPost: false,
  contactInWelsh: false,
  contactDetailsEnteredManually: null,
}

// ready for further test migrations but not in use yet
// const defaultCorrespondentTrustCorporation = {
//   who: "attorney",
//   name: null,
//   email: {"address": "opglpademo+trustcorp@gmail.com"},
//   phone: null,
//   address: {
//     address1: "1 Laburnum Place",
//     address2: "Sketty",
//     address3: "Swansea, Abertawe",
//     postcode: "SA2 8HT",
//   },
//   company: "Standard Trust",
//   contactByPost: false,
//   contactInWelsh: false,
//   contactDetailsEnteredManually: true,
// }

const defaultPayment = {
  method: null,
  email: null,
  amount: 92,
  reference: null,
  gatewayReference: null,
  date: null,
  reducedFeeReceivesBenefits: null,
  reducedFeeAwardedDamages: null,
  reducedFeeLowIncome: null,
  reducedFeeUniversalCredit: null,
}

const defaultLPA = {
  type: "health-and-welfare"
}

// Builds the body of a create LPA request for a HW LPA, from the defaults above. Each option adds the
// matching section.
function buildHwLpa({
  donor,
  attorneys,
  replacementAttorneys,
  certificateProvider,
  peopleToNotify,
  instructions,
  applicant,
  correspondent,
  whoAreYou,
  repeatApplication,
  payment,
}) {
  const document = { ...defaultLPA };
  const metadata = {};
  const lpa = { document, metadata };

  if (donor) {
    document.donor = defaultDonor;
    document.primaryAttorneyDecisions = {
      canSustainLife: true,
      how: null,
      when: null,
      howDetails: null,
    };
  }

  if (attorneys) {
    document.primaryAttorneys = [
      { ...defaultFirstPrimaryAttorney, id: 1 },
      { ...defaultSecondPrimaryAttorney, id: 2 },
    ];
    document.primaryAttorneyDecisions.how = 'jointly-attorney-severally';
  }

  if (replacementAttorneys) {
    document.replacementAttorneys = [
      { ...defaultFirstReplacementAttorney, id: 1 },
      { ...defaultSecondReplacementAttorney, id: 2 },
    ];
    document.replacementAttorneyDecisions = {
      how: 'jointly-attorney-severally',
      when: 'last',
      howDetails: null,
    };
    metadata['replacement-attorneys-confirmed'] = true;
  }

  if (certificateProvider) {
    document.certificateProvider = defaultCertificateProvider;
  }

  if (peopleToNotify) {
    document.peopleToNotify = [{ ...defaultPersonToNotify, id: 1 }];
  }

  if (instructions) {
    document.instruction = 'Some instructions';
    document.preference = 'Some preferences';
  }

  if (applicant) {
    document.whoIsRegistering = 'donor';
  }

  if (correspondent) {
    document.correspondent = defaultCorrespondent;
  }

  if (whoAreYou) {
    lpa.whoAreYou = { who: 'donor', qualifier: null };
  }

  if (repeatApplication !== undefined) {
    metadata['replacement-attorneys-confirmed'] = true;
    metadata['repeat-application-confirmed'] = true;
    metadata['people-to-notify-confirmed'] = true;

    if (repeatApplication) {
      lpa.repeatCaseNumber = 12345678;
    }
  }

  if (payment) {
    lpa.payment = { ...defaultPayment, ...payment };
  }

  return lpa;
}

function createUserWithLpa(lpa) {
  return cy
    .request({
      method: 'POST',
      url: '/testing/cypress-fixture/users',
      body: { users: [{ lpaCount: 1, lpa }] },
    })
    .then((response) => response.body.users[0]);
}

function createHwLpaFixture(description, options) {
  createUserWithLpa(buildHwLpa(options)).then(({ email, userId, lpaIds }) => {
    cy.task(
      'log',
      `Created HW LPA test fixture with ${description} through the fixture endpoint with id ${lpaIds[0]} for user ${email}`,
    );
    cy.wrap({ email, userId, lpaIds }).as('fixtureUser');
    cy.wrap(lpaIds[0]).as('lpaId');
  });
}

// For tagged Scenarios, clean up lpa test fixture used by the scenario
// but only if we're not running under CI. In CI we leave it intact for
// the next scenario, to simulate the user journey
Before({ tags: '@CleanupFixtures' }, () => {
  // Set by the fixture endpoint steps, which create an LPA owned by a new user rather than the seeded one
  cy.wrap(null).as('fixtureUser');

  if (!Cypress.env('CI')) {
    cy.wrap(null).as('lpaId');
    cy.wrap(null).as('signedUpUserEmail');
  }
});

After({ tags: '@CleanupFixtures' }, () => {
  cy.log('cleaning up fixtures');
  if (!Cypress.env('CI')) {
    cy.get('@fixtureUser').then((fixtureUser) => {
      // The LPA belongs to the fixture user, so the seeded user cannot delete it
      if (fixtureUser !== null) {
        return;
      }

      cy.get('@lpaId').then((lpaId) => {
        if (lpaId !== null) {
          cy.runPythonApiCommand('deleteLpa.py -i ' + lpaId)
            .its('stdout')
            .then((deleteResult) => {
              cy.log(
                'Deleting test fixture lpa with id ' +
                  lpaId +
                  ' gave result ' +
                  deleteResult,
              );
            });
        }
      });
    });

    cy.get('@signedUpUserEmail').then((signedUpUserEmail) => {
      if (signedUpUserEmail !== null) {
        cy.runPythonApiCommand(
          'manageUsers.py deleteIfExists ' +
            signedUpUserEmail +
            ' ' +
            Cypress.env('seeded_password'),
        )
          .its('stdout')
          .then((deleteResult) => {
            cy.log(
              'Deleting user with ID ' +
                signedUpUserEmail +
                ' gave result ' +
                deleteResult,
            );
          });
      }
    });
  }
});

// please refer to source of createLpa.py, for meaning of arguments

Then(`I create PF LPA test fixture`, () => {
  cy.runPythonApiCommand('createLpa.py')
    .its('stdout')
    .as('lpaId')
    .then((lpaId) => {
      cy.log('Created PF LPA test fixture through the API with id ' + lpaId);
    });
});

Then(`I create HW LPA test fixture`, () => {
  createHwLpaFixture('no sections', {});
});

Then(`I create PF LPA test fixture with a donor`, () => {
  cy.runPythonApiCommand('createLpa.py -d')
    .its('stdout')
    .as('lpaId')
    .then((lpaId) => {
      cy.log(
        'Created PF LPA test fixture with donor through the API with id ' +
          lpaId,
      );
    });
});

Then(`I create HW LPA test fixture with a donor`, () => {
  createHwLpaFixture('donor', { donor: true });
});

Then(`I create PF LPA test fixture with a donor and attorneys`, () => {
  cy.runPythonApiCommand('createLpa.py -d -a')
    .its('stdout')
    .as('lpaId')
    .then((lpaId) => {
      cy.log(
        'Created PF LPA test fixture with donor and attorneys through the API with id ' +
          lpaId,
      );
    });
});

Then(`I create HW LPA test fixture with a donor and attorneys`, () => {
  createHwLpaFixture('donor and attorneys', { donor: true, attorneys: true });
});

Then(
  `I create PF LPA test fixture with a donor, attorneys and replacement attorneys`,
  () => {
    cy.runPythonApiCommand('createLpa.py -d -a -r')
      .its('stdout')
      .as('lpaId')
      .then((lpaId) => {
        cy.log(
          'Created PF LPA test fixture with donor, attorneys, replacement attorneys through the API with id ' +
            lpaId,
        );
      });
  },
);

Then(
  `I create HW LPA test fixture with a donor, attorneys and replacement attorneys`,
  () => {
    createHwLpaFixture('donor, attorneys, replacement attorneys', {
      donor: true,
      attorneys: true,
      replacementAttorneys: true,
    });
  },
);

Then(
  `I create PF LPA test fixture with donor, attorneys, replacement attorneys, cert provider`,
  () => {
    cy.runPythonApiCommand('createLpa.py -d -a -r -cp')
      .its('stdout')
      .as('lpaId')
      .then((lpaId) => {
        cy.log(
          'Created PF LPA test fixture with donor, attorneys, replacement attorneys, cert provider through the API with id ' +
            lpaId,
        );
      });
  },
);

Then(
  `I create HW LPA test fixture with donor, attorneys, replacement attorneys, cert provider`,
  () => {
    createHwLpaFixture('donor, attorneys, replacement attorneys, cert provider', {
      donor: true,
      attorneys: true,
      replacementAttorneys: true,
      certificateProvider: true,
    });
  },
);

Then(
  `I create PF LPA test fixture with donor, attorneys, replacement attorneys, cert provider, people to notify`,
  () => {
    cy.runPythonApiCommand('createLpa.py -d -a -r -cp -pn')
      .its('stdout')
      .as('lpaId')
      .then((lpaId) => {
        cy.log(
          'Created PF LPA test fixture with donor, attorneys, replacement attorneys, cert provider, people to notify through the API with id ' +
            lpaId,
        );
      });
  },
);

Then(
  `I create HW LPA test fixture with donor, attorneys, replacement attorneys, cert provider, people to notify`,
  () => {
    createHwLpaFixture(
      'donor, attorneys, replacement attorneys, cert provider, people to notify',
      {
        donor: true,
        attorneys: true,
        replacementAttorneys: true,
        certificateProvider: true,
        peopleToNotify: true,
      },
    );
  },
);

Then(
  `I create PF LPA test fixture with donor, attorneys, replacement attorneys, cert provider, people to notify, instructions, preferences`,
  () => {
    cy.runPythonApiCommand('createLpa.py -d -a -r -cp -pn -i')
      .its('stdout')
      .as('lpaId')
      .then((lpaId) => {
        cy.log(
          'Created PF LPA test fixture with donor, attorneys, replacement attorneys, cert provider, people to notify, instructions, preferences through the API with id ' +
            lpaId,
        );
      });
  },
);

Then(
  `I create HW LPA test fixture with donor, attorneys, replacement attorneys, cert provider, people to notify, instructions, preferences`,
  () => {
    createHwLpaFixture(
      'donor, attorneys, replacement attorneys, cert provider, people to notify, instructions, preferences',
      {
        donor: true,
        attorneys: true,
        replacementAttorneys: true,
        certificateProvider: true,
        peopleToNotify: true,
        instructions: true,
      },
    );
  },
);

Then(
  `I create PF LPA test fixture with donor, single attorney, cert provider, people to notify, instructions, preferences`,
  () => {
    cy.runPythonApiCommand('createLpa.py -d -asingle -cp -pn -i')
      .its('stdout')
      .as('lpaId')
      .then((lpaId) => {
        cy.log(
          'Created HW LPA test fixture with donor, single attorney, cert provider, people to notify, instructions, preferences through the API with id ' +
            lpaId,
        );
      });
  },
);

Then(
  `I create HW LPA test fixture with donor, attorneys, replacement attorneys, cert provider, people to notify, instructions, preferences, applicant`,
  () => {
    createHwLpaFixture(
      'donor, attorneys, replacement attorneys, cert provider, people to notify, instructions, preferences, applicant',
      {
        donor: true,
        attorneys: true,
        replacementAttorneys: true,
        certificateProvider: true,
        peopleToNotify: true,
        instructions: true,
        applicant: true,
      },
    );
  },
);

Then(
  `I create PF LPA test fixture with donor, attorneys, replacement attorneys, cert provider, people to notify, instructions, preferences, applicant`,
  () => {
    cy.runPythonApiCommand('createLpa.py -d -a -r -cp -pn -i -w donor')
      .its('stdout')
      .as('lpaId')
      .then((lpaId) => {
        cy.log(
          'Created PF LPA test fixture with donor, attorneys, replacement attorneys, cert provider, people to notify, instructions, preferences, applicant through the API with id ' +
            lpaId,
        );
      });
  },
);

Then(
  `I create PF LPA test fixture with donor, single attorney, cert provider, people to notify, instructions, preferences, applicant`,
  () => {
    cy.runPythonApiCommand('createLpa.py -d -asingle -cp -pn -i -w donor')
      .its('stdout')
      .as('lpaId')
      .then((lpaId) => {
        cy.log(
          'Created PF LPA test fixture with donor, single attorney, cert provider, people to notify, instructions, preferences, applicant through the API with id ' +
            lpaId,
        );
      });
  },
);

Then(
  `I create HW LPA test fixture with donor, attorneys, replacement attorneys, cert provider, people to notify, instructions, preferences, applicant, correspondent`,
  () => {
    createHwLpaFixture(
      'donor, attorneys, replacement attorneys, cert provider, people to notify, instructions, preferences, applicant, correspondent',
      {
        donor: true,
        attorneys: true,
        replacementAttorneys: true,
        certificateProvider: true,
        peopleToNotify: true,
        instructions: true,
        applicant: true,
        correspondent: true,
      },
    );
  },
);

Then(
  `I create PF LPA test fixture with donor, attorneys, replacement attorneys, cert provider, people to notify, instructions, preferences, applicant, correspondent`,
  () => {
    cy.runPythonApiCommand(
      'createLpa.py -d -a -r -cp -pn -i -w donor -co donor',
    )
      .its('stdout')
      .as('lpaId')
      .then((lpaId) => {
        cy.log(
          'Created PF LPA test fixture with donor, attorneys, replacement attorneys, cert provider, people to notify, instructions, preferences, applicant, correspondent through the API with id ' +
            lpaId,
        );
      });
  },
);

Then(
  `I create HW LPA test fixture with donor, attorneys, replacement attorneys, cert provider, people to notify, instructions, preferences, applicant, correspondent, who are you`,
  () => {
    createHwLpaFixture(
      'donor, attorneys, replacement attorneys, cert provider, people to notify, instructions, preferences, applicant, correspondent, who are you',
      {
        donor: true,
        attorneys: true,
        replacementAttorneys: true,
        certificateProvider: true,
        peopleToNotify: true,
        instructions: true,
        applicant: true,
        correspondent: true,
        whoAreYou: true,
      },
    );
  },
);

Then(
  `I create PF LPA test fixture with donor, attorneys, replacement attorneys, cert provider, people to notify, instructions, preferences, applicant, correspondent, who are you`,
  () => {
    cy.runPythonApiCommand(
      'createLpa.py -d -a -r -cp -pn -i -w donor -co donor -y',
    )
      .its('stdout')
      .as('lpaId')
      .then((lpaId) => {
        cy.log(
          'Created PF LPA test fixture with donor, attorneys, replacement attorneys, cert provider, people to notify, instructions, preferences, applicant, correspondent,  who are you through the API with id ' +
            lpaId,
        );
      });
  },
);

Then(
  `I create HW LPA test fixture with donor, attorneys, replacement attorneys, cert provider, people to notify, instructions, preferences, applicant, correspondent, who are you, repeat application`,
  () => {
    createHwLpaFixture(
      'donor, attorneys, replacement attorneys, cert provider, people to notify, instructions, preferences, applicant, correspondent, who are you, repeat application',
      {
        donor: true,
        attorneys: true,
        replacementAttorneys: true,
        certificateProvider: true,
        peopleToNotify: true,
        instructions: true,
        applicant: true,
        correspondent: true,
        whoAreYou: true,
        repeatApplication: true,
      },
    );
  },
);

Then(
  `I create PF LPA test fixture with donor, attorneys, replacement attorneys, cert provider, people to notify, instructions, preferences, applicant, correspondent, who are you, repeat application`,
  () => {
    cy.runPythonApiCommand(
      'createLpa.py -d -a -r -cp -pn -i -w donor -co donor -y -ra true',
    )
      .its('stdout')
      .as('lpaId')
      .then((lpaId) => {
        cy.log(
          'Created PF LPA test fixture with donor, attorneys, replacement attorneys, cert provider, people to notify, instructions, preferences, applicant, correspondent, who are you, repeat application through the API with id ' +
            lpaId,
        );
      });
  },
);

Then(
  `I create HW LPA test fixture with donor, attorneys, replacement attorneys, cert provider, people to notify, instructions, preferences, applicant, correspondent, who are you, not repeat application, fee reduction`,
  () => {
    createHwLpaFixture(
      'donor, attorneys, replacement attorneys, cert provider, people to notify, instructions, preferences, applicant, correspondent, who are you, not repeat application, fee reduction',
      {
        donor: true,
        attorneys: true,
        replacementAttorneys: true,
        certificateProvider: true,
        peopleToNotify: true,
        instructions: true,
        applicant: true,
        correspondent: true,
        whoAreYou: true,
        repeatApplication: false,
        payment: { method: 'cheque' },
      },
    );
  },
);

Then(
  `I create PF LPA test fixture with donor, attorneys, replacement attorneys, cert provider, people to notify, instructions, preferences, applicant, correspondent, who are you, repeat application, fee reduction`,
  () => {
    cy.runPythonApiCommand(
      'createLpa.py -d -a -r -cp -pn -i -w donor -co donor -y -ra true -pa low-income-claiming-reduction',
    )
      .its('stdout')
      .as('lpaId')
      .then((lpaId) => {
        cy.log(
          'Created PF LPA test fixture with donor, attorneys, replacement attorneys, cert provider, people to notify, instructions, preferences, applicant, correspondent, who are you, repeat application, fee reduction through the API with id ' +
            lpaId,
        );
      });
  },
);

Then(
  `I create PF LPA test fixture with donor, single attorney, cert provider, instructions, preferences, applicant, correspondent, who are you, repeat application, fee reduction`,
  () => {
    cy.runPythonApiCommand(
      'createLpa.py -d -asingle -cp -i -w donor -co donor -y -ra true -pa low-income-claiming-reduction',
    )
      .its('stdout')
      .as('lpaId')
      .then((lpaId) => {
        cy.log(
          'Created PF LPA test fixture with donor, single attorney, cert provider, people to notify, instructions, preferences, applicant, correspondent, who are you, repeat application, fee reduction through the API with id ' +
            lpaId,
        );
      });
  },
);

Then(
  `I create PF LPA test fixture with donor, single attorney, cert provider, instructions, preferences, applicant, trustcorp as correspondent, who are you as first primary attorney, not repeat application, on benefits fee reduction`,
  () => {
    cy.runPythonApiCommand(
      'createLpa.py -d -asingle -cp -i -w 1 -co trustcorp -y -ra false -pa on-benefits',
    )
      .its('stdout')
      .as('lpaId')
      .then((lpaId) => {
        cy.log(
          'Created PF LPA test fixture with donor, single attorney, cert provider, people to notify, instructions, preferences, applicant, correspondent, who are you as first primary attorney, not repeat application, on benefits fee reduction through the API with id ' +
            lpaId,
        );
      });
  },
);

Then(`an existing user has the email {string}`, (email) => {
  cy.runPythonApiCommand(
    'manageUsers.py getOrCreate ' +
      email +
      ' ' +
      Cypress.env('seeded_password'),
  )
    .its('stdout')
    .then((getUserResult) => {
      const getUserResultObj = JSON.parse(getUserResult);
      if (getUserResultObj.success) {
        cy.wrap(email).as('signedUpUserEmail');
        cy.log('Got user with email ' + email);
      } else {
        cy.log('Unable to get or create user with email ' + email);
      }
    });
});

Given('I create a new user with an LPA that is ready to pay', () => {
  cy.request({
    method: 'POST',
    url: '/testing/cypress-fixture/user-and-ready-to-pay-lpa',
  })
    .then((response) => response.body)
    .then(({ email, password, userId, lpaIds, userFullName }) => {
      cy.task('log', `Created fixture user ${email} with ready-to-pay LPA ${lpaIds[0]}`);
      cy.wrap({ email, password, userId, lpaIds, userFullName }).as('fixtureUser');
      // existing steps (e.g. "I am taken to the complete page") read the LPA id from @lpaId
      cy.wrap(lpaIds[0]).as('lpaId');
    });
});
