( function () {
	'use strict';

	const resource = '../../res/smw/special/ext.smw.special.browse.js';

	let post;

	QUnit.module( 'ext.smw.special.browse', QUnit.newMwEnvironment( {
		beforeEach: () => {
			post = sinon.stub().returns( $.Deferred() );
			sinon.stub( mw, 'Api' ).returns( { post } );
			sinon.stub( mw.loader, 'load' );
			sinon.stub( mw.loader, 'using' ).returns( $.Deferred() );
		}
	} ) );

	const factbox = ( content ) =>
		`<div class="smw-browse-content"><div class="smw-factbox">${ content }</div></div>`;

	const link = ( cssClass ) => `<a href="#" class="${ cssClass }"></a>`;

	function addBrowseBox( { dbkey = 'Foo', options = {}, content = '' } ) {
		return $( '<div>' )
			.addClass( 'smw-browse' )
			.attr( {
				'data-mw-smw-browse-subject': JSON.stringify( { dbkey, ns: 0, iw: '', subobject: 'Bar' } ),
				'data-mw-smw-browse-options': JSON.stringify( options )
			} )
			.html( factbox( content ) )
			.appendTo( document.body );
	}

	async function loadResource() {
		delete require.cache[ require.resolve( resource ) ];
		require( resource );
		await $.ready;
	}

	// Mirrors what the API returns: a whole browse box followed by its modules.
	const answer = ( content ) => ( {
		query: `<div class="smw-browse">${ factbox( content ) }</div>` +
			'<div class="smw-browse-modules" data-modules="[&quot;ext.foo&quot;]"></div>'
	} );

	function answerWith( content ) {
		post.callsFake( () => $.Deferred().resolve( answer( content ) ) );
	}

	function click( $link, eventProperties = {} ) {
		const event = $.Event( 'click', eventProperties );
		$link.trigger( event );
		return event;
	}

	const lastParams = () => JSON.parse( post.lastCall.args[ 0 ].params );

	QUnit.test( 'content is requested in the language of its labels, not the interface language', async ( assert ) => {
		mw.config.set( 'wgUserLanguage', 'de' );
		addBrowseBox( { options: { lang: 'fr' } } );

		await loadResource();

		assert.strictEqual( post.firstCall.args[ 0 ].uselang, 'fr' );
	} );

	QUnit.test.each( 'a link requests the same subject with its own option', {
		'hide groups': [ 'smw-browse-hide-group', { group: 'hide' } ],
		'show groups': [ 'smw-browse-show-group', { group: 'show' } ],
		'hide incoming': [ 'smw_browse_hide_incoming', { dir: 'out', offset: 0 } ],
		'show incoming': [ 'smw_browse_show_incoming', { dir: 'both' } ]
	}, async ( assert, [ cssClass, expectedOptions ] ) => {
		const $box = addBrowseBox( { content: link( cssClass ) } );
		await loadResource();

		const event = click( $box.find( 'a' ) );

		assert.true( event.isDefaultPrevented(), 'the browser does not follow the link' );
		assert.deepEqual( lastParams(), {
			subject: 'Foo',
			ns: 0,
			iw: '',
			subobject: 'Bar',
			options: expectedOptions,
			type: 'html'
		} );
	} );

	QUnit.test( 'an update keeps the language and the earlier choices', async ( assert ) => {
		const $box = addBrowseBox( {
			options: { lang: 'fr' },
			content: link( 'smw-browse-hide-group' ) + link( 'smw_browse_hide_incoming' )
		} );
		await loadResource();

		click( $box.find( '.smw-browse-hide-group' ) );
		click( $box.find( '.smw_browse_hide_incoming' ) );

		assert.strictEqual( post.lastCall.args[ 0 ].uselang, 'fr' );
		assert.deepEqual( lastParams().options, { lang: 'fr', group: 'hide', dir: 'out', offset: 0 } );
	} );

	QUnit.test( 'links in updated content work, and each update replaces the one before', async ( assert ) => {
		answerWith( link( 'smw-browse-hide-group' ) );
		const $box = addBrowseBox( {} );
		await loadResource();

		answerWith( link( 'smw-browse-show-group' ) );
		click( $box.find( '.smw-browse-hide-group' ) );
		answerWith( link( 'smw-browse-hide-group' ) );
		click( $box.find( '.smw-browse-show-group' ) );

		assert.strictEqual( lastParams().options.group, 'show' );
		assert.strictEqual( $box.find( '.smw-browse-hide-group' ).length, 1 );
		assert.strictEqual( $box.find( '.smw-browse-show-group' ).length, 0 );
		assert.strictEqual( $box.find( '.smw-browse-content' ).length, 1 );
		assert.deepEqual( mw.loader.load.args, [ [ [ 'ext.foo' ] ], [ [ 'ext.foo' ] ], [ [ 'ext.foo' ] ] ] );
	} );

	QUnit.test( 'a late answer does not replace that of a newer request', async ( assert ) => {
		const initialRequest = $.Deferred();
		post.returns( initialRequest );
		const $box = addBrowseBox( { content: link( 'smw-browse-hide-group' ) } );
		await loadResource();

		answerWith( 'Updated' );
		click( $box.find( 'a' ) );
		initialRequest.resolve( answer( 'Initial' ) );

		assert.strictEqual( $box.text(), 'Updated' );
	} );

	QUnit.test( 'a late failure is not reported over the content of a newer request', async ( assert ) => {
		const initialRequest = $.Deferred();
		post.returns( initialRequest );
		const $box = addBrowseBox( { content: link( 'smw-browse-hide-group' ) } );
		await loadResource();

		answerWith( 'Updated' );
		click( $box.find( 'a' ) );
		initialRequest.reject( 'http', {} );

		assert.strictEqual( $box.text(), 'Updated' );
	} );

	QUnit.test( 'a choice whose request failed is not applied by the next link', async ( assert ) => {
		answerWith( link( 'smw-browse-hide-group' ) + link( 'smw_browse_show_incoming' ) );
		const $box = addBrowseBox( { options: { dir: 'out' } } );
		await loadResource();

		post.callsFake( () => $.Deferred().reject( 'http', {} ) );
		click( $box.find( '.smw_browse_show_incoming' ) );
		click( $box.find( '.smw-browse-hide-group' ) );

		assert.deepEqual( lastParams().options, { dir: 'out', group: 'hide' } );
	} );

	QUnit.test( 'a link updates the box it is in', async ( assert ) => {
		const $first = addBrowseBox( { dbkey: 'First', content: link( 'smw-browse-hide-group' ) } );
		const $second = addBrowseBox( { dbkey: 'Second', content: 'Second box' } );
		await loadResource();

		answerWith( 'Updated' );
		click( $first.find( 'a' ) );

		assert.strictEqual( lastParams().subject, 'First' );
		assert.strictEqual( $first.text(), 'Updated' );
		assert.strictEqual( $second.text(), 'Second box' );
	} );

	QUnit.test.each( 'a click that opens the link in a new tab or window is left to the browser', [
		'ctrlKey', 'metaKey', 'shiftKey'
	], async ( assert, key ) => {
		const $box = addBrowseBox( { content: link( 'smw-browse-hide-group' ) } );
		await loadResource();

		const event = click( $box.find( 'a' ), { [ key ]: true } );

		assert.false( event.isDefaultPrevented() );
		assert.true( post.calledOnce, 'only the initial request was sent' );
	} );

	QUnit.test( 'links are followed when the page was rendered without the API', async ( assert ) => {
		const $box = $( '<div>' )
			.addClass( 'smw-browse' )
			.html( factbox( link( 'smw-browse-hide-group' ) ) )
			.appendTo( document.body );
		await loadResource();

		const event = click( $box.find( 'a' ) );

		assert.false( event.isDefaultPrevented() );
	} );
}() );
