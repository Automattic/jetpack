import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import fs from 'node:fs';
import http from 'node:http';
import os from 'node:os';
import path from 'node:path';
import process from 'node:process';
import { afterEach, beforeEach, describe, test } from 'node:test';

const toolsDir = import.meta.dirname;
const realCurl = [ '/usr/bin/curl', '/usr/local/bin/curl' ].find( fs.existsSync );

const PARTNER_SECRET = 'partner"secret\\with$pecial';
const PARTNER_TOKEN = 'PARTNERTOKEN';
const SITE_TOKEN = 'SITETOKEN';

// Runs the real curl, but against the plain HTTP test server.
const CURL_STUB = `#!/bin/sh
printf 'curl %s\\n' "$*" >> "$STUB_LOG/argv"
for arg; do
	shift
	set -- "$@" "$(printf '%s' "$arg" | sed 's#^https://#http://#')"
done
sed 's#"https://#"http://#' | ${ realCurl } "$@"
`;

const ECHO_STUB = `#!/bin/sh
printf 'echo %s\\n' "$*" >> "$STUB_LOG/argv"
printf '%s\\n' "$*"
`;

const WP_STUB = `#!/bin/sh
printf 'wp %s\\n' "$*" >> "$STUB_LOG/argv"
env >> "$STUB_LOG/wp-visible"
ps -ww -o args= -p "$PPID" >> "$STUB_LOG/wp-visible"
# Rewind standard input, as site code could, to see whether WP-CLI can read back what the script read.
case "$*" in
	*"--skip-wordpress"* | *"--prompt=token"* ) ;;
	* ) perl -e 'seek STDIN, 0, 0; print <STDIN>' >> "$STUB_LOG/wp-stdin" 2>/dev/null ;;
esac
case "$*" in
	*"--skip-wordpress"* ) cat ;;
	*"option get home"* ) echo 'https://tenant.example' ;;
	*"option get siteurl"* ) printf '%s\\n' "$STUB_SITEURL" ;;
	*"plugin list"* ) printf 'akismet\\njetpack\\n' ;;
	*" eval "* ) printf '%s\\n' "$STUB_SITE_STATE" ;;
	*"--prompt=token"*"authorize_user"* )
		token=$( cat )
		printf '%s\\n' "$token" >> "$STUB_LOG/authorize-stdin"
		printf "wp jetpack authorize_user --token='%s'\\n" "$token"
		exit "\${STUB_AUTHORIZE_EXIT:-0}" ;;
esac
`;

// A WP-CLI command that runs wp another way, as a partner might through sudo or docker exec.
const WRAPPER_STUB = `#!/bin/sh
echo wrapped >> "$STUB_LOG/wrapped"
exec wp "$@"
`;

let dir, server, requests, tokenResponse;

beforeEach( async () => {
	dir = fs.mkdtempSync( path.join( os.tmpdir(), 'partner-scripts-' ) );
	fs.mkdirSync( path.join( dir, 'bin' ) );
	for ( const [ name, code ] of Object.entries( {
		curl: CURL_STUB,
		echo: ECHO_STUB,
		wp: WP_STUB,
		'wp-wrapper': WRAPPER_STUB,
		'wp-no-stdin': '#!/bin/sh\nexec wp "$@" </dev/null\n',
	} ) ) {
		fs.writeFileSync( path.join( dir, 'bin', name ), code, { mode: 0o755 } );
	}

	requests = [];
	tokenResponse = JSON.stringify( { access_token: PARTNER_TOKEN } );
	server = http.createServer( ( req, res ) => {
		let body = '';
		req.on( 'data', chunk => ( body += chunk ) );
		req.on( 'end', () => {
			requests.push( { url: req.url, authorization: req.headers.authorization, body } );
			if ( req.url === '/oauth2/token' ) {
				res.end( tokenResponse );
			} else {
				res.end( JSON.stringify( { success: true, access_token: SITE_TOKEN } ) );
			}
		} );
	} );
	await new Promise( resolve => server.listen( 0, '127.0.0.1', resolve ) );
} );

afterEach( async () => {
	await new Promise( resolve => server.close( resolve ) );
	fs.rmSync( dir, { recursive: true, force: true } );
} );

const readLog = name => {
	const file = path.join( dir, name );
	return fs.existsSync( file ) ? fs.readFileSync( file, 'utf8' ) : '';
};

const lacks = ( text, value ) => assert.ok( ! text.includes( value ), `Found ${ value }` );

/**
 * Run one of the partner scripts against the stubs.
 *
 * @param {string}                script  - Script file name.
 * @param {string[]}              args    - Script arguments.
 * @param {object}                env     - Extra environment variables.
 * @param {string|{file: string}} [input] - Standard input, or a file to use as standard input.
 * @return {Promise<{code: number, stdout: string, stderr: string}>} Result.
 */
function run( script, args, env = {}, input = '' ) {
	return new Promise( ( resolve, reject ) => {
		const stdinFile = input.file && fs.openSync( input.file, 'r' );
		const child = spawn( 'sh', [ path.join( toolsDir, script ), ...args ], {
			stdio: [ stdinFile || 'pipe', 'pipe', 'pipe' ],
			env: {
				PATH: `${ dir }/bin:${ process.env.PATH }`,
				HOME: dir,
				JETPACK_START_API_HOST: `127.0.0.1:${ server.address().port }`,
				STUB_LOG: dir,
				STUB_SITEURL: 'https://tenant.example',
				STUB_SITE_STATE: 'jetpack-site:1234',
				...env,
			},
		} );
		let stdout = '';
		let stderr = '';
		child.stdout.on( 'data', chunk => ( stdout += chunk ) );
		child.stderr.on( 'data', chunk => ( stderr += chunk ) );
		// node:test has no default time limit, so a script that never ends must fail its test, not hang it.
		const timer = setTimeout( () => child.kill( 'SIGKILL' ), 20000 );
		child.on( 'error', reject );
		child.on( 'close', code => {
			clearTimeout( timer );
			resolve( { code, stdout, stderr } );
		} );
		if ( stdinFile ) {
			fs.closeSync( stdinFile );
			return;
		}
		// The script may close standard input before the write lands.
		child.stdin.on( 'error', error => error.code !== 'EPIPE' && reject( error ) );
		child.stdin.end( input );
	} );
}

const credentials = [ '--partner_id=123', `--partner_secret=${ PARTNER_SECRET }` ];
const provisionArgs = [ ...credentials, '--user=admin', '--wpcom_user_id=5', '--plan=free' ];

for ( const [ script, args ] of [
	[ 'partner-cancel.sh', credentials ],
	[ 'partner-provision.sh', provisionArgs ],
] ) {
	describe( script, () => {
		test( 'keeps credentials out of command lines and away from WordPress', async () => {
			const { code } = await run( script, args, { CLIENT_SECRET: 'exported' } );

			assert.equal( code, 0 );
			for ( const log of [ readLog( 'argv' ), readLog( 'wp-visible' ) ] ) {
				lacks( log, PARTNER_SECRET );
				lacks( log, PARTNER_TOKEN );
				lacks( log, SITE_TOKEN );
			}
		} );

		test( 'runs every WP-CLI call through --wp-cli-path', async () => {
			const { code } = await run( script, [ ...args, `--wp-cli-path=${ dir }/bin/wp-wrapper` ] );

			assert.equal( code, 0 );
			const wpCalls = readLog( 'argv' ).match( /^wp /gm )?.length;
			assert.ok( wpCalls > 0 );
			assert.equal( readLog( 'wrapped' ).match( /^wrapped$/gm )?.length, wpCalls );
		} );

		test( 'reads the secret from a file on standard input, which WP-CLI cannot rewind to', async () => {
			const secretFile = path.join( dir, 'secret' );
			fs.writeFileSync( secretFile, `${ PARTNER_SECRET }\n` );
			const { code } = await run(
				script,
				[
					...args.filter( arg => ! arg.startsWith( '--partner_secret' ) ),
					'--partner-secret-stdin',
				],
				{},
				{ file: secretFile }
			);

			assert.equal( code, 0 );
			lacks( readLog( 'wp-visible' ), PARTNER_SECRET );
			lacks( readLog( 'wp-stdin' ), PARTNER_SECRET );
		} );

		test( 'ignores a .curlrc that the site could have written', async () => {
			const other = `http://127.0.0.1:${ server.address().port }/other-host`;
			fs.writeFileSync( path.join( dir, '.curlrc' ), `url = "${ other }"\n` );
			await run( script, args );

			const urls = requests.map( ( { url } ) => url );
			assert.ok( urls.includes( '/oauth2/token' ) );
			assert.ok( ! urls.includes( '/other-host' ) );
		} );

		test( 'reads a token response with spaces', async () => {
			tokenResponse = `{ "access_token" : "${ PARTNER_TOKEN }" }`;
			await run( script, args );

			assert.equal( requests[ 1 ]?.authorization, `Bearer ${ PARTNER_TOKEN }` );
		} );

		test( 'sends the tracking ID exactly as given', async () => {
			await run( script, [ ...args, '--partner-tracking-id=Agency + West' ] );

			const url = requests.find( request => request.url.startsWith( '/rest/' ) )?.url ?? '';
			assert.equal(
				new URL( url, 'http://localhost' ).searchParams.get( 'partner_tracking_id' ),
				'Agency + West'
			);
		} );

		test( 'sends the secret to the token endpoint unchanged', async () => {
			await run( script, args );

			const body = requests.find( ( { url } ) => url === '/oauth2/token' ).body;
			const sent = body.includes( 'form-data' ) ? body : new URLSearchParams( body ).toString();
			const expected = body.includes( 'form-data' )
				? PARTNER_SECRET
				: new URLSearchParams( { client_secret: PARTNER_SECRET } ).toString();
			assert.ok( sent.includes( expected ) );
		} );
	} );
}

describe( 'partner-cancel.sh', () => {
	test( 'cancels the plan with a request of its own', async () => {
		const { code, stdout } = await run( 'partner-cancel.sh', credentials );

		assert.equal( code, 0 );
		assert.ok(
			requests.some(
				( { url, authorization } ) =>
					url === '/rest/v1.3/jpphp/1234/partner-cancel' &&
					authorization === `Bearer ${ PARTNER_TOKEN }`
			)
		);
		assert.ok( stdout.includes( '"success":true' ) );
	} );

	test( 'reports rejected credentials in its own error format', async () => {
		tokenResponse = '{"error":"invalid_client","error_description":"Unknown \\"client\\""}';
		const { code, stdout } = await run( 'partner-cancel.sh', credentials );

		assert.equal( code, 1 );
		assert.equal(
			stdout,
			'{"success":false,"error_code":"invalid_client","error_message":"Unknown \\"client\\""}\n'
		);
	} );

	for ( const [ name, state, errorCode ] of [
		[ 'safe mode', 'jetpack-safe-mode', 'site_in_safe_mode' ],
		[ 'a path in the site ID', 'jetpack-site:1/../../x', 'invalid_site' ],
		[ 'no answer from WordPress', '', 'invalid_site' ],
	] ) {
		test( `does not call the API with ${ name }`, async () => {
			const { code, stdout } = await run( 'partner-cancel.sh', credentials, {
				STUB_SITE_STATE: state,
			} );

			assert.equal( code, 1 );
			assert.ok( stdout.includes( `"error_code":"${ errorCode }"` ) );
			assert.deepEqual( requests, [] );
		} );
	}
} );

describe( 'partner-provision.sh', () => {
	test( 'does not let the site URL add another request', async () => {
		const other = `https://127.0.0.1:${ server.address().port }/other-host`;
		const { code, stderr } = await run( 'partner-provision.sh', provisionArgs, {
			STUB_SITEURL: `https://tenant.example --url ${ other }`,
		} );

		assert.equal( code, 1 );
		assert.ok( stderr.includes( '"error_code":"invalid_siteurl"' ) );
		assert.ok( ! requests.some( ( { url } ) => url === '/other-host' ) );
	} );

	test( 'sends the request fields and passes the site token on standard input', async () => {
		const key = path.join( dir, 'key' );
		fs.writeFileSync( key, 'KEYCONTENTS' );
		const { code, stdout } = await run( 'partner-provision.sh', [
			...provisionArgs,
			`--ssh-private-key=${ key }`,
			'--ssh-pass=a b;"c',
		] );

		assert.equal( code, 0 );
		assert.equal( stdout, `{"success":true,"access_token":"${ SITE_TOKEN }"}\n` );
		const { body } = requests.find( ( { url } ) => url.startsWith( '/rest/v1.3/jpphp/provision' ) );
		for ( const [ name, value ] of Object.entries( {
			local_user: 'admin',
			wpcom_user_id: '5',
			plan: 'free',
			siteurl: 'https://tenant.example',
			ssh_private_key: 'KEYCONTENTS',
			ssh_pass: 'a b;"c',
		} ) ) {
			assert.ok( body.includes( `name="${ name }"\r\n\r\n${ value }\r\n` ), name );
		}
		assert.equal( readLog( 'authorize-stdin' ), `${ SITE_TOKEN }\n` );
	} );

	test( 'stops before any request when WP-CLI does not get standard input', async () => {
		const { code, stderr } = await run( 'partner-provision.sh', [
			...provisionArgs,
			`--wp-cli-path=${ dir }/bin/wp-no-stdin`,
		] );

		assert.equal( code, 1 );
		assert.ok( stderr.includes( '"error_code":"wp_cli_no_stdin"' ) );
		assert.deepEqual( requests, [] );
	} );

	test( 'reports a failed authorization', async () => {
		const { code, stderr } = await run( 'partner-provision.sh', provisionArgs, {
			STUB_AUTHORIZE_EXIT: '1',
		} );

		assert.equal( code, 1 );
		assert.ok( stderr.includes( '"error_code":"authorization_failure"' ) );
	} );
} );
