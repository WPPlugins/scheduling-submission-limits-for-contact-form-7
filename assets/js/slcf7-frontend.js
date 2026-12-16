/**
 * Frontend Flatpickr date restriction initializer for Contact Form 7.
 *
 * @package SLCF7
 */

( function () {
	'use strict';

	function initFormDatePickers( form ) {
		var configInput = form.querySelector( 'input[name="_slcf7_date_config"]' );
		var dateInputs  = form.querySelectorAll( 'input.wpcf7-date' );

		if ( ! configInput || ! dateInputs.length || typeof window.flatpickr !== 'function' ) {
			return;
		}

		var config;
		try {
			config = JSON.parse( configInput.value );
		} catch ( e ) {
			return;
		}

		var disabledWeekdays = Array.isArray( config.disabledWeekdays ) ? config.disabledWeekdays : [];
		var disabledDates    = Array.isArray( config.disabledDates ) ? config.disabledDates : [];
		var disableRules     = [];

		if ( disabledDates.length ) {
			disabledDates.forEach(
				function ( d ) {
					disableRules.push( d );
				}
			);
		}

		if ( disabledWeekdays.length ) {
			disableRules.push(
				function ( date ) {
					return disabledWeekdays.indexOf( date.getDay() ) !== -1;
				}
			);
		}

		dateInputs.forEach(
			function ( input ) {
				if ( input._flatpickr ) {
						return;
				}

				var fpOptions = {
					dateFormat: 'Y-m-d',
					allowInput: false,
					disableMobile: true
				};

				if ( config.minDate ) {
						fpOptions.minDate = config.minDate;
				}
				if ( config.maxDate ) {
					fpOptions.maxDate = config.maxDate;
				}
				if ( disableRules.length ) {
					fpOptions.disable = disableRules;
				}

				window.flatpickr( input, fpOptions );
			}
		);
	}

	function initAll() {
		var forms = document.querySelectorAll( 'form.wpcf7-form' );
		forms.forEach( initFormDatePickers );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', initAll );
	} else {
		initAll();
	}

	document.addEventListener( 'wpcf7mailsent', initAll );
} )();
