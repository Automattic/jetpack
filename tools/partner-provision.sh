#!/usr/bin/env sh

# accepts: partner client ID and secret key, and some site info
# executes wp-cli command to provision Jetpack site for given partner

usage () {
	echo 'Usage: partner-provision.sh \
	--partner_id=partner_id \
	(--partner-secret-stdin | --partner_secret=partner_secret) \
	--user=wp_user_id \
	[--wp-cli-path=/usr/local/bin/wp]
	[--plan=plan_name] \
	[--wpcom_user_id=1234] \
	[--wpcom_user_email=wpcom_user_email] \
	[--url=http://example.com] \
	[--force_connect=1] \
	[--force_register=1] \
	[--allow-root] \
	[--partner-tracking-id=1] \
	[--ssh-host=example.com] \
	[--ssh-user=user_name] \
	[--ssh-pass=user_pass] \
	[--ssh-private-key=/path/to/private_key] \
	[--ssh-port=22] \
	[--ftp-host=example.com] \
	[--ftp-user=user_name] \
	[--ftp-pass=user_pass] \
	[--ftp-port=21]
Prefer --partner-secret-stdin, which reads the secret from standard input: other processes can read command lines.
The WP-CLI command must pass on standard input (for example, docker exec -i).
WP-CLI runs the code of the site. If that code must not reach the memory of this script, use a WP-CLI command that switches to the user of the site.'
}

# Note: this script should always be designed to keep wp-cli OPTIONAL
# so that it can be run outside of the WordPress installation.
WP_CLI_COMMAND="wp"

# An exported variable stays exported when reassigned, which would pass it on to WP-CLI.
unset CLIENT_ID CLIENT_SECRET ACCESS_TOKEN ACCESS_TOKEN_JSON PROVISION_REQUEST PROVISION_REQUEST_CONFIG

SECRET_STDIN=0

# Default API host that can be overridden.
if [ -z "$JETPACK_START_API_HOST" ]; then
	JETPACK_START_API_HOST='public-api.wordpress.com'
fi

PROVISION_REQUEST_CONFIG=""
PROVISION_REQUEST_URL="https://$JETPACK_START_API_HOST/rest/v1.3/jpphp/provision"

# Print a curl config line: name = "value".
curl_option() {
	printf '%s = "%s"\n' "$1" "$( printf '%s' "$2" | tr '\r\n' '  ' | sed 's/[\\"]/\\&/g' )"
}

# Add a field to the provision request. The value is always sent as is.
add_field() {
	PROVISION_REQUEST_CONFIG="$PROVISION_REQUEST_CONFIG
$( curl_option form-string "$1=$2" )"
}

# Percent-encode a value for a query string, byte by byte. The mask is for bash 3.2, which reads high bytes as negative.
url_encode() (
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

for i in "$@"; do
	shift
	case $i in
		-c=* | --partner_id=* )
			CLIENT_ID="${i#*=}"
			;;
		-s=* | --partner_secret=* )
			CLIENT_SECRET="${i#*=}"
			continue
			;;
		--partner-secret-stdin )
			SECRET_STDIN=1
			;;
		-i=* | --user_id=* | --user=* )
			WP_USER="${i#*=}"
			add_field local_user "${i#*=}"
			;;
		-w=* | --wpcom_user_id=* )
			WPCOM_USER_ID=${i#*=}
			add_field wpcom_user_id "${i#*=}"
			;;
		-e=* | --wpcom_user_email=* )
			add_field wpcom_user_email "${i#*=}"
			;;
		-p=* | --plan=* )
			add_field plan "${i#*=}"
			;;
		-u=* | --url=* )
			SITEURL="${i#*=}"
			;;
		--force_register=* )
			add_field force_register "${i#*=}"
			;;
		--force_connect=* )
			add_field force_connect "${i#*=}"
			;;
		--partner-tracking-id=* )
			PARTNER_TRACKING_ID="${i#*=}"
			;;
		--ssh-host=* )
			add_field ssh_host "${i#*=}"
			;;
		--ssh-user=* )
			add_field ssh_user "${i#*=}"
			;;
		--ssh-pass=* )
			add_field ssh_pass "${i#*=}"
			;;
		--ssh-private-key=* )
			# The only field that reads its value from a file.
			case ${i#*=} in
				- | /dev/stdin | /dev/fd/0 | /proc/self/fd/0 )
					echo "--ssh-private-key cannot read from standard input. Pass the path of a file." >&2
					exit 1
					;;
			esac
			PROVISION_REQUEST_CONFIG="$PROVISION_REQUEST_CONFIG
$( curl_option form "ssh_private_key=<${i#*=}" )"
			;;
		--ssh-port=* )
			add_field ssh_port "${i#*=}"
			;;
		--ftp-host=* )
			add_field ftp_host "${i#*=}"
			;;
		--ftp-user=* )
			add_field ftp_user "${i#*=}"
			;;
		--ftp-pass=* )
			add_field ftp_pass "${i#*=}"
			;;
		--ftp-port=* )
			add_field ftp_port "${i#*=}"
			;;
		--allow-root )
			ALLOW_ROOT=1
			;;
		--wp-cli-path=* )
			WP_CLI_COMMAND="${i#*=}"
			;;
		-h | --help )
			usage
			exit
			;;
		* )
			usage >&2
			exit 1
	esac
	set -- "$@" "$i"
done

# WP-CLI runs the site's code, which can read this script's command line. Start again without the secret in it.
if [ -n "$CLIENT_SECRET" ]; then
	if [ ! -f "$0" ]; then
		echo "Save this script to a file to use --partner_secret, or use --partner-secret-stdin." >&2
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

if [ "$CLIENT_ID" = "" ] || [ "$CLIENT_SECRET" = "" ] || [ "$WP_USER" = "" ]; then
	usage >&2
	exit 1
fi

if [ -n "$PARTNER_TRACKING_ID" ]; then
	PROVISION_REQUEST_URL="$PROVISION_REQUEST_URL?partner_tracking_id=$( url_encode "$PARTNER_TRACKING_ID" )"
fi

# Global arguments for WP-CLI.
set -- "--user=$WP_USER"
if [ -n "$SITEURL" ]; then
	set -- "$@" "--url=$SITEURL"
fi
if [ -n "$ALLOW_ROOT" ]; then
	set -- "$@" --allow-root
fi

# Not quoting $WP_CLI_COMMAND here and below, so that it can hold a command with arguments.
WP_CLI_CHECK=$($WP_CLI_COMMAND --skip-plugins --skip-themes option get home 2>/dev/null)
if [ -z "$WP_CLI_CHECK" ]; then
	WP_CLI_EXISTS=0
else
	WP_CLI_EXISTS=1
fi

if [ "$WP_CLI_EXISTS" -eq "1" ]; then
	set -- "$@" --skip-themes "--skip-plugins=$( $WP_CLI_COMMAND --skip-themes --skip-plugins plugin list --field=name | grep -v '^jetpack$' | tr '\n' ',' )"
fi

# The site token goes to WP-CLI on standard input. Check that it gets there before WordPress.com provisions the site.
if [ "$WP_CLI_EXISTS" -eq "1" ] && [ -n "$WPCOM_USER_ID" ]; then
	STDIN_CHECK=$( echo stdin-ok | $WP_CLI_COMMAND ${ALLOW_ROOT:+--allow-root} eval 'echo trim( (string) fgets( STDIN ) );' --skip-wordpress 2>/dev/null )
	if [ "$STDIN_CHECK" != "stdin-ok" ]; then
		echo '{"success":false,"error_code":"wp_cli_no_stdin","error_message":"The WP-CLI command must pass on standard input, for example docker exec -i."}' >&2
		exit 1
	fi
fi

jetpack_shell_is_errored() {
	if [ -z "$1" ]; then
		exit 1
	fi

	JSON_ERROR=$( jetpack_echo_key_from_json "$1" error )

	if [ -z "$JSON_ERROR" ]; then
		return 1
	else
		return 0
	fi
}

jetpack_echo_key_from_json() {
	if [ -z "$1" ]; then
		exit 1
	fi

	# Builtins and standard input only: a value passed to an external command shows up in process lists.
	printf '%s\n' "$1" | sed -nE "s/.*\"$2\"[[:space:]]*:[[:space:]]*\"(([^\"\\\\]|\\\\.)*)\".*/\1/p" | sed 's/\\\(.\)/\1/g'
}

# Fetch an access token using our client ID/secret.
# -q: the site's code may be able to write ~/.curlrc.
ACCESS_TOKEN_JSON=$(
	{
		curl_option form-string "client_id=$CLIENT_ID"
		curl_option form-string "client_secret=$CLIENT_SECRET"
		curl_option form-string 'grant_type=client_credentials'
		curl_option form-string 'scope=jetpack-partner'
	} | curl -q \
		--silent \
		--config - \
		--request POST \
		--url "https://$JETPACK_START_API_HOST/oauth2/token" \
		--header 'cache-control: no-cache' \
		--header 'content-type: multipart/form-data;' \
		--header "Host: public-api.wordpress.com"
)
unset CLIENT_SECRET

if jetpack_shell_is_errored "$ACCESS_TOKEN_JSON"; then
	printf '%s\n' "$ACCESS_TOKEN_JSON" >&2
	exit 1
fi

ACCESS_TOKEN=$( jetpack_echo_key_from_json "$ACCESS_TOKEN_JSON" access_token )

# If we don't have an access token, we can't go further.
if [ -z "$ACCESS_TOKEN" ] || [ "$ACCESS_TOKEN" = "" ]; then
	printf '%s\n' "$ACCESS_TOKEN_JSON" >&2
	exit 1
fi

# Silently ensure Jetpack is active
if [ "$WP_CLI_EXISTS" -eq "1" ]; then
	$WP_CLI_COMMAND "$@" plugin activate jetpack >/dev/null 2>&1
fi

if [ -z "$SITEURL" ] && [ "$WP_CLI_EXISTS" -eq "1" ]; then
	# The site controls this value, so use it only if it is a single URL.
	SITEURL=$( $WP_CLI_COMMAND "$@" option get siteurl | grep -E '^https?://[^[:space:]]+$' | tail -n 1 )
	if [ -z "$SITEURL" ]; then
		echo '{"success":false,"error_code":"invalid_siteurl","error_message":"Could not read a valid site URL from WordPress. Pass it with --url."}' >&2
		exit 1
	fi
fi

add_field siteurl "$SITEURL"

PROVISION_REQUEST=$(
	{
		curl_option header "authorization: Bearer $ACCESS_TOKEN"
		printf '%s\n' "$PROVISION_REQUEST_CONFIG"
	} | curl -q \
		--silent \
		--config - \
		--request POST \
		--url "$PROVISION_REQUEST_URL" \
		--header "Host: public-api.wordpress.com" \
		--header 'cache-control: no-cache' \
		--header 'content-type: multipart/form-data;'
)

if [ -z "$PROVISION_REQUEST" ]; then
	echo "{\"success\":false,\"error_code\":\"unknown_error\",\"error_message\":\"Empty response from server\"}" >&2
fi

if jetpack_shell_is_errored "$PROVISION_REQUEST"; then
	printf '%s\n' "$PROVISION_REQUEST" >&2
	exit 1
fi

# Get the access token for the Jetpack connection.
ACCESS_TOKEN=$( jetpack_echo_key_from_json "$PROVISION_REQUEST" access_token )

# If we have an access token, set it and activate default modules!
if [ ! -z "$ACCESS_TOKEN" ] && [ "$ACCESS_TOKEN" != "" ] && [ ! -z "$WPCOM_USER_ID" ] && [ "$WP_CLI_EXISTS" -eq "1" ]; then
	# WP-CLI asks for the token on standard input, and repeats it in its output.
	if ! printf '%s\n' "$ACCESS_TOKEN" | $WP_CLI_COMMAND "$@" --prompt=token jetpack authorize_user >/dev/null; then
		echo '{"success":false,"error_code":"authorization_failure","error_message":"WP-CLI could not authorize the user. Check that the WP-CLI command passes on standard input."}' >&2
		exit 1
	fi
fi

printf '%s\n' "$PROVISION_REQUEST"
exit 0
