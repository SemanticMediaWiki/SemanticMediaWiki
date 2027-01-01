/**
 * @license GNU GPL v2+
 * @since 2.5
 *
 * @author mwjames
 */

/*global jQuery, mediaWiki, mw, smw */
( function ( $, mw ) {

	'use strict';

	/**
	 * @since  2.5.0
	 * @constructor
	 *
	 * @param {Object} mwApi
	 * @param {Object} util
	 *
	 * @return {this}
	 */
	var browse = function ( mwApi ) {

		this.VERSION = "3.0.0";
		this.api = mwApi;

		return this;
	};

	/**
	 * @since 2.5
	 * @method
	 *
	 * @param {Object} context
	 */
	browse.prototype.setContext = function( context ) {
		this.context = context;
		this.options = context.data( 'mw-smw-browse-options' );
		this.shownOptions = this.options;

		return this;
	}

	/**
	 * @since 2.5
	 * @method
	 */
	browse.prototype.requestHTML = function() {

		var self = this,
			subject = self.context.data( 'mw-smw-browse-subject' ),
			options = self.options;

		var request = self.api.post( {
			action: "smwbrowse",
			browse: "subject",
			uselang: options.lang,
			params: JSON.stringify( {
				subject: subject.dbkey,
				ns: subject.ns,
				iw: subject.iw,
				subobject: subject.subobject,
				options: options,
				type: 'html'
			} )
		} );

		// A late answer must not replace that of a newer request
		self.latestRequest = request;

		request.done( function( data ) {
			if ( request !== self.latestRequest ) {
				return;
			}

			self.shownOptions = options;
			self.context.html( data.query );
			self.triggerEvents();
		} ).fail( function( xhr, status, error ) {
			if ( request !== self.latestRequest ) {
				return;
			}

			self.options = self.shownOptions;
			self.reportError( xhr, status, error );
		} );
	}

	/**
	 * @since 3.0
	 * @method
	 *
	 * @param {Object} opts
	 */
	browse.prototype.doUpdate = function( opts ) {
		this.options = $.extend( {}, this.options, opts );
		this.requestHTML();
	}

	/**
	 * @since 2.5
	 * @method
	 *
	 * @param {object} xhr
	 * @param {object} status
	 * @param {object} error
	 */
	browse.prototype.reportError = function( xhr, status, error ) {

		var text = 'The API encountered an unknown error';

		if ( status.hasOwnProperty( 'xhr' ) ) {
			var xhr = status.xhr;

			if ( xhr.hasOwnProperty( 'statusText' ) ) {
				text = 'The API returned with: ' + xhr.statusText.replace(/\<br \/\>/g," " );
			};

			if ( xhr.hasOwnProperty( 'responseText' ) ) {
				text = xhr.responseText.replace(/\<br \/\>/g," " ).replace(/#/g, "<br\>#" );
			};
		}

		if ( status.hasOwnProperty( 'error' ) ) {
			text = '<b>' + status.error.code + '</b><br\>' + status.error.info.replace(/#/g, "<br\>#" );
		}

		this.context.find( '.smw-browse-content' ).prepend( text ).addClass( 'error' );
	}

	/**
	 * @since 2.5
	 * @method
	 */
	browse.prototype.triggerEvents = function() {

		var self = this;
		var form = self.context.find( '.smw-browse-search' );

		form.trigger( 'smw.page.autocomplete' , {
			'context': form
		} );

		mw.loader.load(
			self.context.find( '.smw-browse-modules' ).data( 'modules' )
		);

		// Re-apply JS-component instances on new content
		// Trigger an event
		mw.hook( 'smw.browse.apiparsecomplete' ).fire( self.context );

		$( document ).trigger( 'SMW::Browse::ApiParseComplete' , {
			'context': self.context
		} );
	}

	var linkOptions = {
		'.smw-browse-hide-group': { "group": "hide" },
		'.smw-browse-show-group': { "group": "show" },
		'.smw_browse_hide_incoming': { "dir": "out", "offset": 0 },
		'.smw_browse_show_incoming': { "dir": "both" }
	};

	$( document ).ready( function() {

		$( '.smw-browse' ).each( function() {
			if ( !$( this )[0].dataset.mwSmwBrowseSubject ) {
				return;
			}

			var context = $( this ),
				instance = new browse( new mw.Api() );

			instance.setContext( context ).requestHTML();

			$.each( linkOptions, function( selector, opts ) {
				context.on( 'click', selector, function( event ) {
					// Leave opening the link in a new tab or window to the browser
					if ( event.ctrlKey || event.metaKey || event.shiftKey || event.altKey ) {
						return;
					}

					event.preventDefault();
					instance.doUpdate( opts );
				} );
			} );
		} );

		var form = $( this ).find( '.smw-browse-search' );

		mw.loader.using( [ 'ext.smw.browse', 'ext.smw.browse.autocomplete' ] ).done( function () {
			form.trigger( 'smw.page.autocomplete' , {
				'context': form
			} );
		} );

	} );

}( jQuery, mediaWiki ) );
