<?php
/**
 * WhatsApp functions: Meta WhatsApp Cloud API client, recipients, message log
 *
 * Each school uses its own WhatsApp Business account: phone number ID,
 * WhatsApp Business Account (WABA) ID and access token are stored per school.
 *
 * @link https://developers.facebook.com/docs/whatsapp/cloud-api
 *
 * @package RosarioSIS
 * @subpackage modules
 */

/**
 * Graph API base URL. Can be overridden in config.inc.php with $WhatsAppGraphURL (tests).
 *
 * @param array $account School account.
 *
 * @return string Base URL, no trailing slash.
 */
function WhatsAppGraphURL( $account )
{
	global $WhatsAppGraphURL;

	$version = ! empty( $account['API_VERSION'] ) ? $account['API_VERSION'] : 'v23.0';

	$base = ! empty( $WhatsAppGraphURL ) ? rtrim( $WhatsAppGraphURL, '/' ) : 'https://graph.facebook.com';

	return $base . '/' . rawurlencode( $version );
}

/**
 * Current school WhatsApp account.
 *
 * @param int $school_id School ID (defaults to current school).
 *
 * @return array|false Account row or false if not set up.
 */
function WhatsAppAccount( $school_id = 0 )
{
	$school_id = $school_id ? (int) $school_id : UserSchool();

	$account = DBGet( "SELECT SCHOOL_ID,PHONE_NUMBER_ID,WABA_ID,ACCESS_TOKEN,APP_SECRET,VERIFY_TOKEN,
		API_VERSION,DISPLAY_PHONE,VERIFIED_NAME
		FROM whatsapp_accounts
		WHERE SCHOOL_ID='" . $school_id . "'" );

	if ( empty( $account[1]['PHONE_NUMBER_ID'] ) || empty( $account[1]['ACCESS_TOKEN'] ) )
	{
		return false;
	}

	return $account[1];
}

/**
 * Call the Graph API.
 *
 * @param array  $account School account.
 * @param string $method  GET or POST.
 * @param string $path    Path after version, e.g. '123/messages'.
 * @param array  $data    Query (GET) or JSON body (POST).
 *
 * @return array [ 'ok' => bool, 'status' => HTTP code, 'data' => decoded JSON, 'error' => message ]
 */
function WhatsAppAPI( $account, $method, $path, $data = [] )
{
	$url = WhatsAppGraphURL( $account ) . '/' . $path;

	if ( $method === 'GET' && $data )
	{
		$url .= '?' . http_build_query( $data );
	}

	$ch = curl_init( $url );

	curl_setopt_array( $ch, WhatsAppCurlOptions( $account, $method, $data ) );

	$response = curl_exec( $ch );

	$result = WhatsAppParseResponse( $ch, $response );

	curl_close( $ch );

	return $result;
}

/**
 * cURL options for a Graph API request.
 *
 * @param array  $account School account.
 * @param string $method  GET or POST.
 * @param array  $data    JSON body (POST).
 *
 * @return array Options.
 */
function WhatsAppCurlOptions( $account, $method, $data )
{
	$options = [
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_CONNECTTIMEOUT => 10,
		CURLOPT_TIMEOUT => 30,
		CURLOPT_HTTPHEADER => [
			'Authorization: Bearer ' . $account['ACCESS_TOKEN'],
			'Content-Type: application/json',
		],
	];

	if ( $method === 'POST' )
	{
		$options[ CURLOPT_POST ] = true;
		$options[ CURLOPT_POSTFIELDS ] = json_encode( $data );
	}

	return $options;
}

/**
 * Parse a Graph API response.
 *
 * @param resource|CurlHandle $ch       cURL handle.
 * @param string|false        $response Response body.
 *
 * @return array [ 'ok', 'status', 'data', 'error' ]
 */
function WhatsAppParseResponse( $ch, $response )
{
	$status = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );

	if ( $response === false )
	{
		return [ 'ok' => false, 'status' => 0, 'data' => [], 'error' => 'Connexion impossible : ' . curl_error( $ch ) ];
	}

	$data = json_decode( $response, true );

	if ( ! is_array( $data ) )
	{
		$data = [];
	}

	if ( $status >= 200 && $status < 300 && empty( $data['error'] ) )
	{
		return [ 'ok' => true, 'status' => $status, 'data' => $data, 'error' => '' ];
	}

	$error = ! empty( $data['error']['message'] ) ? $data['error']['message'] : 'Erreur HTTP ' . $status;

	if ( ! empty( $data['error']['error_data']['details'] ) )
	{
		$error .= ' (' . $data['error']['error_data']['details'] . ')';
	}

	if ( ! empty( $data['error']['code'] )
		&& strpos( $error, '#' . $data['error']['code'] ) === false )
	{
		$error = '[' . $data['error']['code'] . '] ' . $error;
	}

	return [ 'ok' => false, 'status' => $status, 'data' => $data, 'error' => $error ];
}

/**
 * Sync approved templates from Meta into whatsapp_templates.
 *
 * @param array $account School account.
 *
 * @return array [ 'ok' => bool, 'count' => n, 'error' => '' ]
 */
function WhatsAppSyncTemplates( $account )
{
	if ( empty( $account['WABA_ID'] ) )
	{
		return [ 'ok' => false, 'count' => 0, 'error' => 'Indiquez l\'identifiant du compte WhatsApp Business (WABA ID).' ];
	}

	$templates = [];

	$params = [ 'fields' => 'name,language,status,category,components', 'limit' => 100 ];

	$path = rawurlencode( $account['WABA_ID'] ) . '/message_templates';

	// Follow pagination (max 10 pages).
	for ( $page = 0; $page < 10; $page++ )
	{
		$result = WhatsAppAPI( $account, 'GET', $path, $params );

		if ( ! $result['ok'] )
		{
			return [ 'ok' => false, 'count' => 0, 'error' => $result['error'] ];
		}

		foreach ( (array) issetVal( $result['data']['data'], [] ) as $template )
		{
			if ( issetVal( $template['status'] ) === 'APPROVED' )
			{
				$templates[] = $template;
			}
		}

		if ( empty( $result['data']['paging']['cursors']['after'] )
			|| empty( $result['data']['paging']['next'] ) )
		{
			break;
		}

		$params['after'] = $result['data']['paging']['cursors']['after'];
	}

	DBQuery( "DELETE FROM whatsapp_templates WHERE SCHOOL_ID='" . (int) $account['SCHOOL_ID'] . "'" );

	foreach ( $templates as $template )
	{
		$body = '';

		foreach ( (array) issetVal( $template['components'], [] ) as $component )
		{
			if ( issetVal( $component['type'] ) === 'BODY' )
			{
				$body = (string) issetVal( $component['text'], '' );
			}
		}

		// Count positional parameters {{1}}, {{2}}...
		preg_match_all( '/\{\{\s*(\d+)\s*\}\}/', $body, $matches );

		$params_count = $matches[1] ? max( array_map( 'intval', $matches[1] ) ) : 0;

		DBInsert( 'whatsapp_templates', [
			'SCHOOL_ID' => (int) $account['SCHOOL_ID'],
			'NAME' => DBEscapeString( mb_substr( (string) $template['name'], 0, 512 ) ),
			'LANGUAGE' => DBEscapeString( mb_substr( (string) issetVal( $template['language'], 'fr' ), 0, 20 ) ),
			'CATEGORY' => DBEscapeString( mb_substr( (string) issetVal( $template['category'], '' ), 0, 50 ) ),
			'BODY' => DBEscapeString( $body ),
			'PARAMS' => $params_count,
		] );
	}

	return [ 'ok' => true, 'count' => count( $templates ), 'error' => '' ];
}

/**
 * Phone number for the API: digits only, DRC local numbers get 243.
 *
 * @param string $phone Phone.
 *
 * @return string Digits, or '' if not a valid number.
 */
function WhatsAppPhoneDigits( $phone )
{
	$phone = trim( (string) $phone );

	$international = strpos( $phone, '+' ) === 0 || strpos( $phone, '00' ) === 0;

	$digits = preg_replace( '/\D/', '', $phone );

	if ( strpos( $phone, '00' ) === 0 )
	{
		$digits = substr( $digits, 2 );
	}

	if ( ! $international )
	{
		if ( preg_match( '/^0(\d{9})$/', $digits, $m ) )
		{
			$digits = '243' . $m[1];
		}
		elseif ( preg_match( '/^\d{9}$/', $digits ) )
		{
			$digits = '243' . $digits;
		}
	}

	return preg_match( '/^\d{10,15}$/', $digits ) ? $digits : '';
}

/**
 * Recipients: parents / guardians (custody) of the given students who have a WhatsApp or phone number.
 * One message per phone number and student.
 *
 * @param array $student_ids Student IDs.
 *
 * @return array [ [ STUDENT_ID, PERSON_ID, PARENT_NAME, PHONE, STUDENT_NAME, CLASS ] ]
 */
function WhatsAppRecipients( $student_ids )
{
	if ( ! $student_ids )
	{
		return [];
	}

	$ids = implode( ',', array_map( 'intval', $student_ids ) );

	// WhatsApp contact first, then other phone contacts, then the address phone.
	$rows = DBGet( "SELECT sjp.STUDENT_ID,p.PERSON_ID,p.FIRST_NAME,p.LAST_NAME,c.VALUE AS PHONE,
		CASE WHEN LOWER(c.TITLE) LIKE '%whatsapp%' THEN 0 ELSE 1 END AS PRIORITY
		FROM students_join_people sjp
		JOIN people p ON p.PERSON_ID=sjp.PERSON_ID
		JOIN people_join_contacts c ON c.PERSON_ID=p.PERSON_ID
		WHERE sjp.STUDENT_ID IN (" . $ids . ")
		AND sjp.CUSTODY='Y'
		UNION ALL
		SELECT sjp.STUDENT_ID,p.PERSON_ID,p.FIRST_NAME,p.LAST_NAME,a.PHONE,2 AS PRIORITY
		FROM students_join_people sjp
		JOIN people p ON p.PERSON_ID=sjp.PERSON_ID
		JOIN address a ON a.ADDRESS_ID=sjp.ADDRESS_ID
		WHERE sjp.STUDENT_ID IN (" . $ids . ")
		AND sjp.CUSTODY='Y'
		AND a.PHONE IS NOT NULL
		ORDER BY PRIORITY" );

	$students = [];

	foreach ( DBGet( "SELECT s.STUDENT_ID,s.LAST_NAME,s.MIDDLE_NAME,s.FIRST_NAME,
		(SELECT gl.TITLE FROM student_enrollment se,school_gradelevels gl
			WHERE se.STUDENT_ID=s.STUDENT_ID AND gl.ID=se.GRADE_ID
			AND se.SYEAR='" . UserSyear() . "' AND se.SCHOOL_ID='" . UserSchool() . "'
			ORDER BY se.START_DATE DESC LIMIT 1) AS CLASS
		FROM students s
		WHERE s.STUDENT_ID IN (" . $ids . ")" ) as $student )
	{
		$students[ $student['STUDENT_ID'] ] = $student;
	}

	$recipients = [];

	// One number per parent: the best one (WhatsApp contact first).
	$person_done = [];

	foreach ( $rows as $row )
	{
		$phone = WhatsAppPhoneDigits( $row['PHONE'] );

		$person_key = $row['STUDENT_ID'] . '-' . $row['PERSON_ID'];

		if ( ! $phone || isset( $person_done[ $person_key ] ) )
		{
			continue;
		}

		$key = $row['STUDENT_ID'] . '-' . $phone;

		if ( isset( $recipients[ $key ] ) )
		{
			continue;
		}

		$person_done[ $person_key ] = true;

		$student = issetVal( $students[ $row['STUDENT_ID'] ], [] );

		$recipients[ $key ] = [
			'STUDENT_ID' => $row['STUDENT_ID'],
			'PERSON_ID' => $row['PERSON_ID'],
			'PARENT_NAME' => trim( $row['FIRST_NAME'] === '-' ? $row['LAST_NAME'] : $row['FIRST_NAME'] . ' ' . $row['LAST_NAME'] ),
			'PHONE' => $phone,
			'STUDENT_NAME' => trim( issetVal( $student['FIRST_NAME'], '' ) . ' ' . mb_strtoupper( issetVal( $student['LAST_NAME'], '' ) ) ),
			'CLASS' => issetVal( $student['CLASS'], '' ),
		];
	}

	return array_values( $recipients );
}

/**
 * Replace placeholders in a parameter: {eleve}, {classe}, {parent}, {ecole}, {date}.
 *
 * @param string $text      Text.
 * @param array  $recipient Recipient.
 *
 * @return string Text.
 */
function WhatsAppFillPlaceholders( $text, $recipient )
{
	static $school = null;

	if ( $school === null )
	{
		$school = (string) DBGetOne( "SELECT TITLE FROM schools
			WHERE ID='" . UserSchool() . "' AND SYEAR='" . UserSyear() . "'" );
	}

	return strtr( (string) $text, [
		'{eleve}' => $recipient['STUDENT_NAME'],
		'{classe}' => $recipient['CLASS'],
		'{parent}' => $recipient['PARENT_NAME'],
		'{ecole}' => $school,
		'{date}' => date( 'd/m/Y' ),
	] );
}

/**
 * Message payload: template with body parameters, or free text.
 *
 * @param string     $phone    Digits.
 * @param array|null $template Template row (NAME, LANGUAGE) or null for free text.
 * @param array      $params   Body parameters (already filled) or [ text ] for free text.
 *
 * @return array Payload.
 */
function WhatsAppPayload( $phone, $template, $params )
{
	if ( ! $template )
	{
		return [
			'messaging_product' => 'whatsapp',
			'recipient_type' => 'individual',
			'to' => $phone,
			'type' => 'text',
			'text' => [ 'preview_url' => false, 'body' => (string) reset( $params ) ],
		];
	}

	$payload = [
		'messaging_product' => 'whatsapp',
		'recipient_type' => 'individual',
		'to' => $phone,
		'type' => 'template',
		'template' => [
			'name' => $template['NAME'],
			'language' => [ 'code' => $template['LANGUAGE'] ],
		],
	];

	if ( $params )
	{
		$parameters = [];

		foreach ( $params as $param )
		{
			// WhatsApp refuses empty parameters and new lines in parameters.
			$parameters[] = [ 'type' => 'text', 'text' => trim( preg_replace( '/\s+/', ' ', (string) $param ) ) ?: '-' ];
		}

		$payload['template']['components'] = [ [ 'type' => 'body', 'parameters' => $parameters ] ];
	}

	return $payload;
}

/**
 * Render the message text as the parent will read it (for the log and the preview).
 *
 * @param array|null $template Template or null.
 * @param array      $params   Parameters.
 *
 * @return string Text.
 */
function WhatsAppRenderText( $template, $params )
{
	if ( ! $template )
	{
		return (string) reset( $params );
	}

	return preg_replace_callback( '/\{\{\s*(\d+)\s*\}\}/', function( $m ) use ( $params )
	{
		return issetVal( $params[ $m[1] - 1 ], $m[0] );
	}, (string) $template['BODY'] );
}

/**
 * Send messages to recipients, 10 at a time, and log each one.
 *
 * @param array      $account    School account.
 * @param array      $recipients Recipients.
 * @param array|null $template   Template or null for free text.
 * @param array      $raw_params Parameters with placeholders (not escaped).
 *
 * @return array [ 'sent' => n, 'failed' => n ]
 */
function WhatsAppSend( $account, $recipients, $template, $raw_params )
{
	$sent = $failed = 0;

	if ( function_exists( 'set_time_limit' ) )
	{
		@set_time_limit( 600 );
	}

	$url = WhatsAppGraphURL( $account ) . '/' . rawurlencode( $account['PHONE_NUMBER_ID'] ) . '/messages';

	foreach ( array_chunk( $recipients, 10 ) as $batch )
	{
		$multi = curl_multi_init();

		$handles = [];

		foreach ( $batch as $i => $recipient )
		{
			$params = array_map( function( $param ) use ( $recipient )
			{
				return WhatsAppFillPlaceholders( $param, $recipient );
			}, $raw_params );

			$payload = WhatsAppPayload( $recipient['PHONE'], $template, $params );

			$ch = curl_init( $url );

			curl_setopt_array( $ch, WhatsAppCurlOptions( $account, 'POST', $payload ) );

			curl_multi_add_handle( $multi, $ch );

			$handles[ $i ] = [ $ch, WhatsAppRenderText( $template, $params ) ];
		}

		do
		{
			$status = curl_multi_exec( $multi, $running );

			if ( $running )
			{
				curl_multi_select( $multi, 1 );
			}
		}
		while ( $running && $status === CURLM_OK );

		foreach ( $handles as $i => $handle )
		{
			list( $ch, $text ) = $handle;

			$result = WhatsAppParseResponse( $ch, curl_multi_getcontent( $ch ) );

			$recipient = $batch[ $i ];

			$wamid = $result['ok'] ? (string) issetVal( $result['data']['messages'][0]['id'], '' ) : '';

			DBInsert( 'whatsapp_messages', [
				'SCHOOL_ID' => UserSchool(),
				'SYEAR' => UserSyear(),
				'STUDENT_ID' => (int) $recipient['STUDENT_ID'],
				'PERSON_ID' => (int) $recipient['PERSON_ID'],
				'PHONE' => $recipient['PHONE'],
				'TEMPLATE_NAME' => $template ? DBEscapeString( $template['NAME'] ) : '',
				'BODY' => DBEscapeString( $text ),
				'WAMID' => DBEscapeString( $wamid ),
				'STATUS' => $result['ok'] ? 'sent' : 'failed',
				'ERROR' => DBEscapeString( mb_substr( $result['error'], 0, 1000 ) ),
				'SENT_BY' => (int) User( 'STAFF_ID' ),
			] );

			$result['ok'] ? $sent++ : $failed++;

			curl_multi_remove_handle( $multi, $ch );

			curl_close( $ch );
		}

		curl_multi_close( $multi );
	}

	return [ 'sent' => $sent, 'failed' => $failed ];
}

/**
 * Students absent (full or half day) on a date, in the current school.
 *
 * @param string $date ISO date.
 *
 * @return array Student IDs.
 */
function WhatsAppAbsentStudents( $date )
{
	$rows = DBGet( "SELECT DISTINCT ad.STUDENT_ID
		FROM attendance_day ad,student_enrollment se
		WHERE ad.SCHOOL_DATE='" . $date . "'
		AND ad.SYEAR='" . UserSyear() . "'
		AND CAST(ad.STATE_VALUE AS numeric)<1
		AND se.STUDENT_ID=ad.STUDENT_ID
		AND se.SYEAR=ad.SYEAR
		AND se.SCHOOL_ID='" . UserSchool() . "'
		AND se.START_DATE<=ad.SCHOOL_DATE
		AND (se.END_DATE IS NULL OR se.END_DATE>=ad.SCHOOL_DATE)" );

	return array_column( $rows, 'STUDENT_ID' );
}

/**
 * Status labels.
 *
 * @return array Status => label.
 */
function WhatsAppStatusLabels()
{
	return [
		'sent' => 'Envoyé',
		'delivered' => 'Reçu',
		'read' => 'Lu',
		'failed' => 'Échec',
	];
}
