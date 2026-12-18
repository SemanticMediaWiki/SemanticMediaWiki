/**
 * Regression tests for the deferred-query module's control initialisation.
 *
 * The module initialises an ion.rangeSlider on #deferred-control, and that
 * library copies the element's data-prefix/postfix/values attributes into its
 * labels via .html(). Those attributes can be authored in ordinary wikitext,
 * so the module must strip every data-* attribute from the control before
 * handing it to the slider, while still starting the slider.
 *
 * @licence GNU GPL v2 or later
 */
( function () {
	'use strict';

	var MODULE = '../../res/smw/deferred/ext.smw.deferred.js';

	function resolvedPromise( value ) {
		var deferred = $.Deferred();
		deferred.resolve( value );
		return deferred.promise();
	}

	// Load the module fresh so its $( document ).ready() scan runs against the
	// DOM built for the current test.
	function loadModule() {
		delete require.cache[ require.resolve( MODULE ) ];

		global.mw.Api = function () {
			return {
				post: function () {
					return resolvedPromise( { parse: { text: { '*': '<div>ok</div>' }, modules: [], jsconfigvars: {} } } );
				}
			};
		};
		global.mw.loader.using = function () {
			return resolvedPromise();
		};
		global.mw.loader.getState = function () {
			return 'ready';
		};

		// Other modules the suite loads, such as the table printer, listen on
		// smw.deferred.query and expect browser libraries these tests lack.
		sinon.stub( global.mw, 'hook' ).returns( {
			add: function () {
				return this;
			},
			remove: function () {
				return this;
			},
			fire: function () {
				return this;
			}
		} );

		require( MODULE );
	}

	function sliderContainer( controlAttributes, dataQuery ) {
		return '<div class="smw-deferred-query"' +
			' data-query=\'' + ( dataQuery || '{"query":"","limit":1,"offset":0,"max":10,"cmd":"ask"}' ) + '\'>' +
			'<div id="deferred-control" data-control="slider"' + ( controlAttributes || '' ) + '></div>' +
			'<div id="deferred-output"></div></div>';
	}

	QUnit.module( 'ext.smw.deferred', QUnit.newMwEnvironment() );

	QUnit.test( 'data-* attributes are stripped from the control before the slider starts', function ( assert ) {
		var done = assert.async();
		var sliderThis = null;
		$.fn.ionRangeSlider = function () {
			sliderThis = this[ 0 ];
			return this;
		};

		document.body.innerHTML = sliderContainer( ' data-prefix="&lt;img src=x&gt;"' );

		loadModule();

		setTimeout( function () {
			assert.notStrictEqual( sliderThis, null, 'the slider was started' );
			assert.strictEqual( sliderThis.getAttribute( 'data-prefix' ), null, 'the author-reachable data-prefix is removed before the slider reads it' );
			done();
		}, 50 );
	} );

	QUnit.test( 'a non-numeric max from data-query cannot reach the slider label', function ( assert ) {
		var done = assert.async();
		var sliderOptions = null;
		$.fn.ionRangeSlider = function ( options ) {
			sliderOptions = options;
			return this;
		};

		document.body.innerHTML = sliderContainer( '', '{"query":"","limit":1,"offset":0,"max":["&lt;img src=x&gt;"],"cmd":"ask"}' );

		loadModule();

		setTimeout( function () {
			assert.notStrictEqual( sliderOptions, null, 'the slider was started' );
			assert.strictEqual( typeof sliderOptions.max, 'number', 'the max handed to the slider is a number, not author markup the slider renders via .html()' );
			done();
		}, 50 );
	} );

	QUnit.test( 'a slider control still initialises', function ( assert ) {
		var done = assert.async();
		var slider = sinon.spy();
		$.fn.ionRangeSlider = slider;

		document.body.innerHTML = sliderContainer();

		loadModule();

		setTimeout( function () {
			assert.strictEqual( slider.callCount, 1, 'the slider is started for a slider control' );
			done();
		}, 50 );
	} );

}() );
