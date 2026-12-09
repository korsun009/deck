/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { randUser } from '../utils/index.js'
import { sampleBoard } from '../utils/sampleBoard.js'

const user = randUser()
const board = sampleBoard()
const modal = '.modal-mask.card-selector'

describe('Dates when creating a card from the upcoming overview', () => {
	before(() => {
		cy.createUser(user)
		cy.login(user)
		cy.createExampleBoard({ user, board })
	})

	beforeEach(() => {
		cy.login(user)
		cy.intercept('POST', '**/ocs/v2.php/apps/deck/api/v1.0/cards').as('createCard')
	})

	/**
	 * Open the creator from the upcoming overview and select a destination.
	 * @param {string} title Title for the new card
	 */
	function openCreateCard(title) {
		cy.visit('/apps/deck')
		cy.get('.board-title [data-cy="action:add-card"]').click()
		cy.get(`${modal} .card-title`).should('be.enabled').type(title)
		cy.get(`${modal} .multiselect-board`).click()
		cy.contains('.vs__dropdown-menu [data-cy="board-select-title"]', board.title).click()
		cy.get(`${modal} .multiselect-list`).click()
		cy.get('.vs__dropdown-menu span[title="TestList"]').click()
	}

	it('keeps dates optional with the default picker setting', () => {
		openCreateCard('Card without dates')
		cy.get(`${modal} [aria-label="Assign a start date to this card…"]`).should('be.visible')
		cy.get(`${modal} [data-cy-card-period]`).should('not.exist')
		cy.contains(`${modal} button`, 'Create card').click()
		cy.wait('@createCard').its('request.body').should('include', { startdate: null, duedate: null })
	})

	it('creates a card with dates from the period picker on a narrow screen', () => {
		cy.request({
			method: 'POST',
			url: `${Cypress.expose('baseUrl')}/ocs/v2.php/apps/deck/api/v1.0/config/periodDatePicker?format=json`,
			auth: { username: user.userId, password: user.password },
			body: { value: true },
		})
		cy.viewport(360, 720)
		cy.clock(new Date(2026, 11, 9, 12).getTime(), ['Date'])
		openCreateCard('Card with a start and due date')
		cy.get(`${modal} .modal-scroller`).should(([scroller]) => {
			expect(scroller.scrollWidth).to.equal(scroller.clientWidth)
		})

		cy.get(`${modal} [data-cy-card-period]`).click()
		cy.get('.period-picker [data-day="2026-12-12"]').click()
		cy.get('.period-picker [data-day="2026-12-13"]').click()
		cy.contains('.period-picker button', 'Apply dates').click()
		cy.contains(`${modal} button`, 'Create card').click()
		cy.wait('@createCard').its('request.body').should('include', {
			startdate: new Date(2026, 11, 12, 0, 0).toISOString(),
			duedate: new Date(2026, 11, 13, 23, 59).toISOString(),
		})
	})
})
