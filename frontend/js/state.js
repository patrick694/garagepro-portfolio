/**
 * GaragePro — Shared Application State
 * Central store for all application data and global variables.
 *
 * @module state
 */

export const API = '/api/v1';

/** @type {string|null} JWT token */
export let token = localStorage.getItem('auth_token');

/** @type {string|null} Refresh token (rotatie) */
export let refreshToken = localStorage.getItem('refresh_token');

/** @type {Object} Global data store for module data */
export const DATA = {};

/** @type {Array} Work orders */
export let allWO = [];

/** @type {Array} Customers */
export let allKlanten = [];

/** @type {Array} Invoices */
export let allFacturen = [];

/** @type {Array} Suppliers */
export let allLeveranciers = [];

/** @type {Array} Purchase orders */
export let allBestellingen = [];

// ── Setters (needed because ES module exports are live bindings) ──

export function setToken(val) { token = val; }
export function setRefreshToken(val) { refreshToken = val; }
export function setAllWO(val) { allWO = val; }
export function setAllKlanten(val) { allKlanten = val; }
export function setAllFacturen(val) { allFacturen = val; }
export function setAllLeveranciers(val) { allLeveranciers = val; }
export function setAllBestellingen(val) { allBestellingen = val; }
