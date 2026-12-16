/**
 * Admin panel interactions for Scheduling & Submission Limits for Contact Form 7.
 *
 * @package SLCF7
 */

( function ( $ ) {
	'use strict';

	$(
		function () {
			// Section tabs inside Scheduling & Limits panel.
			var $tabs   = $( '.slcf7-tabs .nav-tab' );
			var $panels = $( '.slcf7-tab-panel' );

			function activateTab( tabKey ) {
				if ( ! tabKey ) {
					return;
				}
				$tabs.each(
					function () {
						var $t       = $( this );
						var isActive = $t.data( 'tab' ) === tabKey;
						$t.toggleClass( 'nav-tab-active', isActive ).attr( 'aria-selected', isActive ? 'true' : 'false' );
					}
				);
					$panels.each(
						function () {
							var $p = $( this );
							$p.toggleClass( 'is-active', $p.data( 'tab' ) === tabKey );
						}
					);
			}

			$tabs.on(
				'click',
				function () {
					var tabKey = $( this ).data( 'tab' );
					activateTab( tabKey );
					try {
						window.sessionStorage.setItem( 'slcf7_active_tab', tabKey );
					} catch ( e ) {
					}
				}
			);

			try {
				var savedTab = window.sessionStorage.getItem( 'slcf7_active_tab' );
				if ( savedTab && $tabs.filter( '[data-tab="' + savedTab + '"]' ).length ) {
					activateTab( savedTab );
				}
			} catch ( e ) {
			}

			// Initialize multi-date Flatpickr for Holidays / Exclusion dates.
			var $holidaysInput = $( '#slcf7-holidays' );
			if ( $holidaysInput.length && typeof window.flatpickr === 'function' ) {
				window.flatpickr(
					$holidaysInput[0],
					{
						mode: 'multiple',
						dateFormat: 'Y-m-d',
						conjunction: ', ',
						allowInput: true
					}
				);
			}

			// AJAX Reset Counter button.
			$( '#slcf7-reset-counter-btn' ).on(
				'click',
				function () {
					var $btn    = $( this );
					var $status = $( '#slcf7-reset-status' );
					var $count  = $( '#slcf7-current-count' );
					var formId  = $btn.data( 'form-id' );

					if ( ! formId || ! window.confirm( slcf7Admin.resetConfirm ) ) {
						return;
					}

					$btn.prop( 'disabled', true );
					$status.text( slcf7Admin.resettingText ).removeClass( 'slcf7-error slcf7-success' );

					$.post(
						slcf7Admin.ajaxUrl,
						{
							action: 'slcf7_reset_counter',
							nonce: slcf7Admin.nonce,
							form_id: formId
						}
					)
					.done(
						function ( response ) {
							if ( response && response.success ) {
									$count.text( '0' );
									$status.text( slcf7Admin.resetDoneText ).addClass( 'slcf7-success' );
							} else {
								$status.text( slcf7Admin.errorText ).addClass( 'slcf7-error' );
							}
						}
					)
					.fail(
						function () {
							$status.text( slcf7Admin.errorText ).addClass( 'slcf7-error' );
						}
					)
					.always(
						function () {
							$btn.prop( 'disabled', false );
						}
					);
				}
			);
		}
	);
} )( jQuery );
