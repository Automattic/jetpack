#!/usr/bin/env sh

# cancel the plan provided for the current site using the given partner keys

usage () {
	echo "Usage: partner-cancel.sh --partner_id=partner_id (--partner-secret-stdin | --partner_secret=partner_secret) [--url=http://example.com] [--allow-root] [--partner-tracking-id=1] [--wp-cli-path=/usr/local/bin/wp]"
	echo "Prefer --partner-secret-stdin, which reads the secret from standard input: other processes can read command lines."
	echo "WP-CLI runs the site's code. If that code must not reach this script's memory, use a wp command that switches to the site's own user."
}

# An exported variable stays exported when reassigned, which would pass it on to WP-CLI.
unset CLIENT_ID CLIENT_SECRET ACCESS_TOKEN ACCESS_TOKEN_JSON

SECRET_STDIN=0
WP_CLI_COMMAND=wp

for i in "$@"; do
	shift
	case $i in
		-c=* | --partner_id=* )     CLIENT_ID="${i#*=}" ;;
		-s=* | --partner_secret=* ) CLIENT_SECRET="${i#*=}"
			continue
			;;
		--partner-secret-stdin )    SECRET_STDIN=1 ;;
		-u=* | --url=* )            SITE_URL="${i#*=}" ;;
		--partner-tracking-id=* )   PARTNER_TRACKING_ID="${i#*=}" ;;
		--allow-root )              ALLOW_ROOT=1 ;;
		--wp-cli-path=* )           WP_CLI_COMMAND="${i#*=}" ;;
		-h | --help )               usage
			exit
			;;
		* )                         usage
			exit 1
	esac
	set -- "$@" "$i"
done

# WP-CLI runs the site's code, which can read this script's command line. Start again without the secret in it.
if [ -n "$CLIENT_SECRET" ]; then
	if [ ! -f "$0" ]; then
		echo "Save this script to a file to use --partner_secret, or use --partner-secret-stdin."
		exit 1
	fi
	[ "$SECRET_STDIN" -eq 1 ] || set -- "$@" --partner-secret-stdin
	exec sh "$0" "$@" <<SECRET
$CLIENT_SECRET
SECRET
fi

if [ "$SECRET_STDIN" -eq 1 ]; then
	IFS= read -r CLIENT_SECRET
fi
exec </dev/null

if [ "$CLIENT_ID" = "" ] || [ "$CLIENT_SECRET" = "" ]; then
	usage
	exit 1
fi

# default API host that can be overridden
if [ -z "$JETPACK_START_API_HOST" ]; then
	JETPACK_START_API_HOST='public-api.wordpress.com'
fi

# Print a curl config line: name = "value".
curl_option () {
	printf '%s = "%s"\n' "$1" "$( printf '%s' "$2" | tr '\r\n' '  ' | sed 's/[\\"]/\\&/g' )"
}

json_error () {
	printf '{"success":false,"error_code":"%s","error_message":"%s"}\n' "$1" "$2"
	exit 1
}

# Print the string value of a key in a JSON object, still escaped as JSON.
json_raw_value () {
	printf '%s\n' "$1" | sed -nE "s/.*\"$2\"[[:space:]]*:[[:space:]]*\"(([^\"\\\\]|\\\\.)*)\".*/\1/p"
}

# Percent-encode a value for a query string, byte by byte. The mask is for bash 3.2, which reads high bytes as negative.
url_encode () (
	LC_ALL=C
	rest=$1
	while [ -n "$rest" ]; do
		tail=${rest#?}
		char=${rest%"$tail"}
		rest=$tail
		case $char in
			[A-Za-z0-9._~-] ) printf '%s' "$char" ;;
			* )               printf '%%%02X' $(( $( printf '%d' "'$char" ) & 255 )) ;;
		esac
	done
)

# set URL arg for multisite compatibility
set --
if [ -n "$SITE_URL" ]; then
	set -- "$@" "--url=$SITE_URL"
fi
if [ -n "$ALLOW_ROOT" ]; then
	set -- "$@" --allow-root
fi

# Not quoting $WP_CLI_COMMAND here and below, so that it can hold a command with arguments.
# silently ensure Jetpack is active
$WP_CLI_COMMAND "$@" --skip-themes --skip-plugins plugin activate jetpack >/dev/null 2>&1

OTHER_PLUGINS=$( $WP_CLI_COMMAND "$@" --skip-themes --skip-plugins plugin list --field=name 2>/dev/null | grep -vE '^jetpack(-dev)?$' | tr '\n' ',' )

# The site only says which site it is. It never gets the partner's credentials.
# Fall back to older Jetpack's own methods: Identity_Crisis arrived in 2021, Status::get_site_suffix() earlier.
SITE_STATE=$( $WP_CLI_COMMAND "$@" --skip-themes "--skip-plugins=$OTHER_PLUGINS" eval '
	$safe_mode = class_exists( Automattic\Jetpack\Identity_Crisis::class )
		? Automattic\Jetpack\Identity_Crisis::validate_sync_error_idc_option()
		: Jetpack::validate_sync_error_idc_option();
	if ( $safe_mode ) {
		echo "\njetpack-safe-mode\n";
		return;
	}
	$id = Jetpack_Options::get_option( "id" );
	if ( ! $id ) {
		$id = method_exists( Automattic\Jetpack\Status::class, "get_site_suffix" )
			? ( new Automattic\Jetpack\Status() )->get_site_suffix()
			: Jetpack::build_raw_urls( get_home_url() );
	}
	echo "\njetpack-site:$id\n";
' )

if printf '%s\n' "$SITE_STATE" | grep -q '^jetpack-safe-mode$'; then
	json_error site_in_safe_mode 'Cannot cancel a plan while in safe mode. See: https://jetpack.com/support/safe-mode/'
fi

# The site controls this value, so allow only an ID or a site slug, such as example.com::blog.
SITE_ID=$( printf '%s\n' "$SITE_STATE" | sed -n 's/^jetpack-site:\([A-Za-z0-9][A-Za-z0-9._~:-]*\)$/\1/p' | grep -v '\.\.' | tail -n 1 )
if [ -z "$SITE_ID" ]; then
	json_error invalid_site 'Could not read the site ID from WordPress with wp eval.'
fi

# fetch an access token using our client ID/secret
# -q: the site's code may be able to write ~/.curlrc
ACCESS_TOKEN_JSON=$(
	{
		curl_option data-urlencode 'grant_type=client_credentials'
		curl_option data-urlencode "client_id=$CLIENT_ID"
		curl_option data-urlencode "client_secret=$CLIENT_SECRET"
		curl_option data-urlencode 'scope=jetpack-partner'
	} | curl -q --silent --config - --url "https://$JETPACK_START_API_HOST/oauth2/token" --header "Host: public-api.wordpress.com"
)

unset CLIENT_SECRET

TOKEN_ERROR=$( json_raw_value "$ACCESS_TOKEN_JSON" error )
if [ -n "$TOKEN_ERROR" ]; then
	TOKEN_ERROR_MESSAGE=$( json_raw_value "$ACCESS_TOKEN_JSON" message )
	json_error "$TOKEN_ERROR" "${TOKEN_ERROR_MESSAGE:-$( json_raw_value "$ACCESS_TOKEN_JSON" error_description )}"
fi

ACCESS_TOKEN=$( json_raw_value "$ACCESS_TOKEN_JSON" access_token | sed 's/\\\(.\)/\1/g' )
if [ -z "$ACCESS_TOKEN" ]; then
	json_error missing_access_token 'Missing or invalid access token'
fi

CANCEL_URL="https://$JETPACK_START_API_HOST/rest/v1.3/jpphp/$SITE_ID/partner-cancel"
if [ -n "$PARTNER_TRACKING_ID" ]; then
	CANCEL_URL="$CANCEL_URL?partner_tracking_id=$( url_encode "$PARTNER_TRACKING_ID" )"
fi

# cancel the partner plan
CANCEL_RESULT=$(
	curl_option header "Authorization: Bearer $ACCESS_TOKEN" |
		curl -q --silent --max-time 60 --config - --request POST --data '' --url "$CANCEL_URL" --header "Host: public-api.wordpress.com"
) || json_error request_failed 'The cancel request failed.'

printf '%s\n' "$CANCEL_RESULT"
