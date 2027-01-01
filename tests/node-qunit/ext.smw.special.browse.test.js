( function () {
	'use strict';

	QUnit.module( 'ext.smw.special.browse', QUnit.newMwEnvironment() );

	QUnit.test( 'content is requested in the language of its labels, not the interface language', async ( assert ) => {
		const post = sinon.stub().returns( $.Deferred() );
		sinon.stub( mw, 'Api' ).returns( { post } );
		sinon.stub( mw.loader, 'using' ).returns( $.Deferred() );

		mw.config.set( 'wgUserLanguage', 'de' );
		$( '<div>' )
			.addClass( 'smw-browse' )
			.attr( {
				'data-mw-smw-browse-subject': JSON.stringify( { dbkey: 'Foo', ns: 0, iw: '', subobject: '' } ),
				'data-mw-smw-browse-options': JSON.stringify( { lang: 'fr' } )
			} )
			.appendTo( document.body );

		require( '../../res/smw/special/ext.smw.special.browse.js' );
		await $.ready;

		assert.strictEqual( post.firstCall.args[ 0 ].uselang, 'fr' );
	} );
}() );
