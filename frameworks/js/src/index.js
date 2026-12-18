/**
 * Point d'entrée du framework : on importe tout depuis ce fichier.
 *
 *   import { h, render, Component, createStore, createRouter } from '/frameworks/js/src/index.js';
 */

export { h, render, TEXT } from './vdom.js';
export { Component } from './component.js';
export { createStore } from './store.js';
export { createRouter, matchPath } from './router.js';
export { createPoller, createServerClock } from './sync.js';
export { createHttpClient, HttpError } from './http.js';
export { announce, focusElement } from './a11y.js';
export { escapeHtml, isSafeUrl } from './security.js';
export { checkProps } from './props.js';
