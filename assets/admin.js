/**
 * Admin UX: submit-time loading state on AgentBadge forms.
 *
 * The Cloud actions (connect / report) block on an outbound HTTP
 * call to agentbadge.xyz — without feedback the page just hangs.
 * On submit we disable the button and show WP core's .spinner
 * plus an action-specific status line. Pure vanilla, no deps.
 */
( function () {
	'use strict';

	var LABELS = {
		agentbadge_scan: 'Scanning locally…',
		agentbadge_connect: 'Contacting AgentBadge Cloud — handshake and baseline report…',
		agentbadge_report_now: 'Sending self-report to AgentBadge Cloud…',
		agentbadge_disconnect: 'Disconnecting…'
	};

	function onSubmit( ev ) {
		var form = ev.target;
		var action = form.querySelector( 'input[name="action"]' );
		var key = action ? action.value : '';
		var label = LABELS[ key ] || 'Working…';
		var button = form.querySelector( 'button[type="submit"]' );

		if ( button ) {
			button.disabled = true;
		}

		var holder = document.createElement( 'span' );
		holder.style.cssText = 'display:inline-flex;align-items:center;gap:6px;margin-left:8px;vertical-align:middle;';
		holder.innerHTML =
			'<span class="spinner is-active" style="float:none;margin:0;"></span>' +
			'<span class="description"></span>';
		holder.querySelector( '.description' ).textContent = label;

		if ( button && button.parentNode ) {
			button.parentNode.appendChild( holder );
		} else {
			form.appendChild( holder );
		}
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		var root = document.querySelector( '.agentbadge-admin' );
		if ( ! root ) {
			return;
		}
		root.addEventListener( 'submit', onSubmit, true );
	} );
} )();
