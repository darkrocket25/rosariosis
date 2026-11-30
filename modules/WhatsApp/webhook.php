<?php
/**
 * WhatsApp webhook: Meta calls this URL with message statuses (sent, delivered, read, failed).
 *
 * URL: https://your-server/modules/WhatsApp/webhook.php?school=SCHOOL_ID
 * Subscribe the "messages" field in the Meta app. Each school has its own verify token
 * and (optionally) app secret, used to check the X-Hub-Signature-256 header.
 *
 * @package RosarioSIS
 * @subpackage modules
 */

chdir( '../../' );

// No login: this is called by Meta.
require_once 'Warehouse.php';

require_once 'modules/WhatsApp/includes/WhatsApp.fnc.php';

$school_id = isset( $_GET['school'] ) ? (int) $_GET['school'] : 0;

$account_RET = $school_id ? DBGet( "SELECT SCHOOL_ID,VERIFY_TOKEN,APP_SECRET
	FROM whatsapp_accounts
	WHERE SCHOOL_ID='" . $school_id . "'" ) : [];

$account = issetVal( $account_RET[1], [] );

if ( ! $account )
{
	http_response_code( 404 );

	exit;
}

// 1. Verification request (GET) when the webhook is set up in Meta.
if ( $_SERVER['REQUEST_METHOD'] === 'GET' )
{
	if ( issetVal( $_GET['hub_mode'] ) === 'subscribe'
		&& ! empty( $account['VERIFY_TOKEN'] )
		&& hash_equals( $account['VERIFY_TOKEN'], (string) issetVal( $_GET['hub_verify_token'], '' ) ) )
	{
		header( 'Content-Type: text/plain' );

		echo (string) issetVal( $_GET['hub_challenge'], '' );

		exit;
	}

	http_response_code( 403 );

	exit;
}

// 2. Notifications (POST).
$body = file_get_contents( 'php://input' );

if ( ! empty( $account['APP_SECRET'] ) )
{
	$signature = isset( $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ) ? $_SERVER['HTTP_X_HUB_SIGNATURE_256'] : '';

	$expected = 'sha256=' . hash_hmac( 'sha256', $body, $account['APP_SECRET'] );

	if ( ! hash_equals( $expected, $signature ) )
	{
		http_response_code( 401 );

		exit;
	}
}

$data = json_decode( $body, true );

// Status order: a late "delivered" must not overwrite "read".
$rank = [ 'sent' => 1, 'delivered' => 2, 'read' => 3, 'failed' => 4 ];

foreach ( (array) issetVal( $data['entry'], [] ) as $entry )
{
	foreach ( (array) issetVal( $entry['changes'], [] ) as $change )
	{
		foreach ( (array) issetVal( $change['value']['statuses'], [] ) as $status )
		{
			$wamid = (string) issetVal( $status['id'], '' );

			$new_status = (string) issetVal( $status['status'], '' );

			if ( ! $wamid || ! isset( $rank[ $new_status ] ) )
			{
				continue;
			}

			$message = DBGet( "SELECT ID,STATUS FROM whatsapp_messages
				WHERE WAMID='" . DBEscapeString( $wamid ) . "'
				AND SCHOOL_ID='" . $school_id . "'
				LIMIT 1" );

			if ( ! $message
				|| issetVal( $rank[ $message[1]['STATUS'] ], 0 ) >= $rank[ $new_status ] )
			{
				continue;
			}

			$error = '';

			if ( $new_status === 'failed' && ! empty( $status['errors'][0] ) )
			{
				$error = '[' . issetVal( $status['errors'][0]['code'], '' ) . '] ' .
					issetVal( $status['errors'][0]['title'], '' ) . ' ' .
					issetVal( $status['errors'][0]['error_data']['details'], '' );
			}

			DBQuery( "UPDATE whatsapp_messages
				SET STATUS='" . $new_status . "'" .
				( $error ? ",ERROR='" . DBEscapeString( mb_substr( trim( $error ), 0, 1000 ) ) . "'" : '' ) . "
				WHERE ID='" . (int) $message[1]['ID'] . "'" );
		}
	}
}

http_response_code( 200 );

echo 'OK';
