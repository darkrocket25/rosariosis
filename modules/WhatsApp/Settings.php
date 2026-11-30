<?php
/**
 * WhatsApp: the school's own WhatsApp Business account
 *
 * @package RosarioSIS
 * @subpackage modules
 */

require_once 'modules/WhatsApp/includes/WhatsApp.fnc.php';

DrawHeader( ProgramTitle() );

$fields = [ 'PHONE_NUMBER_ID', 'WABA_ID', 'ACCESS_TOKEN', 'APP_SECRET', 'VERIFY_TOKEN', 'API_VERSION' ];

if ( $_REQUEST['modfunc'] === 'save'
	&& AllowEdit() )
{
	$values = [];

	foreach ( $fields as $field )
	{
		if ( ! isset( $_REQUEST['values'][ $field ] ) )
		{
			continue;
		}

		$value = trim( $_REQUEST['values'][ $field ] );

		// Secrets: an empty field keeps the saved value.
		if ( in_array( $field, [ 'ACCESS_TOKEN', 'APP_SECRET' ] ) && $value === '' )
		{
			continue;
		}

		$values[ $field ] = $value;
	}

	if ( isset( $values['API_VERSION'] )
		&& ! preg_match( '/^v\d+\.\d+$/', $values['API_VERSION'] ) )
	{
		$values['API_VERSION'] = 'v23.0';
	}

	$exists = DBGetOne( "SELECT 1 FROM whatsapp_accounts WHERE SCHOOL_ID='" . UserSchool() . "'" );

	if ( $exists )
	{
		DBUpdate( 'whatsapp_accounts', $values, [ 'SCHOOL_ID' => UserSchool() ] );
	}
	else
	{
		DBInsert( 'whatsapp_accounts', [ 'SCHOOL_ID' => UserSchool() ] + $values );
	}

	$account = WhatsAppAccount();

	if ( $account )
	{
		// Check the connection and get the number's display name.
		$result = WhatsAppAPI(
			$account,
			'GET',
			rawurlencode( $account['PHONE_NUMBER_ID'] ),
			[ 'fields' => 'display_phone_number,verified_name' ]
		);

		if ( $result['ok'] )
		{
			DBUpdate( 'whatsapp_accounts', [
				'DISPLAY_PHONE' => DBEscapeString( (string) issetVal( $result['data']['display_phone_number'], '' ) ),
				'VERIFIED_NAME' => DBEscapeString( (string) issetVal( $result['data']['verified_name'], '' ) ),
			], [ 'SCHOOL_ID' => UserSchool() ] );

			$note[] = button( 'check' ) . '&nbsp;Connexion réussie : ' .
				htmlspecialchars( issetVal( $result['data']['verified_name'], '' ) . ' ' .
					issetVal( $result['data']['display_phone_number'], '' ), ENT_QUOTES );

			$sync = WhatsAppSyncTemplates( WhatsAppAccount() );

			if ( $sync['ok'] )
			{
				$note[] = button( 'check' ) . '&nbsp;' . $sync['count'] . ' modèle(s) de message approuvé(s) récupéré(s).';
			}
			else
			{
				$error[] = 'Modèles non récupérés : ' . htmlspecialchars( $sync['error'], ENT_QUOTES );
			}
		}
		else
		{
			$error[] = 'Connexion à WhatsApp impossible : ' . htmlspecialchars( $result['error'], ENT_QUOTES ) .
				'. Vérifiez l\'identifiant du numéro et le jeton d\'accès.';
		}
	}

	$_REQUEST['modfunc'] = false;
}

if ( $_REQUEST['modfunc'] === 'sync'
	&& AllowEdit() )
{
	$account = WhatsAppAccount();

	$sync = $account ? WhatsAppSyncTemplates( $account ) : [ 'ok' => false, 'error' => 'Compte non configuré.' ];

	if ( $sync['ok'] )
	{
		$note[] = button( 'check' ) . '&nbsp;' . $sync['count'] . ' modèle(s) de message approuvé(s) récupéré(s).';
	}
	else
	{
		$error[] = htmlspecialchars( $sync['error'], ENT_QUOTES );
	}

	$_REQUEST['modfunc'] = false;
}

echo ErrorMessage( isset( $error ) ? $error : [] );
echo ErrorMessage( isset( $note ) ? $note : [], 'note' );

$account_RET = DBGet( "SELECT PHONE_NUMBER_ID,WABA_ID,ACCESS_TOKEN,APP_SECRET,VERIFY_TOKEN,API_VERSION,DISPLAY_PHONE,VERIFIED_NAME
	FROM whatsapp_accounts
	WHERE SCHOOL_ID='" . UserSchool() . "'" );

$account = issetVal( $account_RET[1], [] );

if ( empty( $account['VERIFY_TOKEN'] ) )
{
	// Suggest a random verify token for the webhook.
	$account['VERIFY_TOKEN'] = bin2hex( random_bytes( 12 ) );
}

echo '<form action="' . URLEscape( 'Modules.php?modname=' . $_REQUEST['modname'] . '&modfunc=save' ) . '" method="POST">';

DrawHeader(
	! empty( $account['DISPLAY_PHONE'] ) ?
		button( 'check' ) . ' Connecté : <b>' . htmlspecialchars( $account['VERIFIED_NAME'] . ' ' . $account['DISPLAY_PHONE'], ENT_QUOTES ) . '</b>' :
		'<span style="color:#b36b00">Aucun compte WhatsApp connecté pour cette école.</span>',
	SubmitButton( 'Enregistrer et tester la connexion' )
);

echo '<br />';

PopTable( 'header', 'Compte WhatsApp Business de l\'école' );

$input = function( $field, $title, $extra = '' ) use ( $account )
{
	$value = issetVal( $account[ $field ], '' );

	if ( in_array( $field, [ 'ACCESS_TOKEN', 'APP_SECRET' ] ) )
	{
		// Never print secrets back.
		$placeholder = $value !== '' ? 'Enregistré (laisser vide pour conserver)' : '';

		return '<input type="password" name="values[' . $field . ']" id="values' . $field . '" value="" autocomplete="off" size="50" placeholder="' .
			AttrEscape( $placeholder ) . '" /><br /><label for="values' . $field . '">' . $title . '</label>';
	}

	return TextInput( $value, 'values[' . $field . ']', $title, 'size="30" ' . $extra, false );
};

echo '<table class="cellpadding-5">
	<tr><td>' . $input( 'PHONE_NUMBER_ID', 'Identifiant du numéro de téléphone (Phone number ID)', 'required' ) . '</td></tr>
	<tr><td>' . $input( 'WABA_ID', 'Identifiant du compte WhatsApp Business (WABA ID)' ) . '</td></tr>
	<tr><td>' . $input( 'ACCESS_TOKEN', 'Jeton d\'accès permanent (utilisateur système)' ) . '</td></tr>
	<tr><td>' . $input( 'API_VERSION', 'Version de l\'API Graph', 'placeholder="v23.0" maxlength="10"' ) . '</td></tr>
	</table>';

PopTable( 'footer' );

echo '<br />';

PopTable( 'header', 'Suivi de la remise des messages (facultatif)' );

$webhook_url = ( isset( $_SERVER['HTTPS'] ) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http' ) . '://' .
	$_SERVER['HTTP_HOST'] . dirname( $_SERVER['SCRIPT_NAME'] ) . '/modules/WhatsApp/webhook.php?school=' . UserSchool();

$webhook_url = str_replace( '//modules', '/modules', $webhook_url );

echo '<p>Pour voir si les messages sont reçus et lus, configurez le webhook de votre application Meta avec :</p>
	<p>URL de rappel : <code>' . htmlspecialchars( $webhook_url, ENT_QUOTES ) . '</code><br />
	Champ à abonner : <code>messages</code></p>';

echo '<table class="cellpadding-5">
	<tr><td>' . $input( 'VERIFY_TOKEN', 'Jeton de vérification (à copier dans Meta)', 'maxlength="100"' ) . '</td></tr>
	<tr><td>' . $input( 'APP_SECRET', 'Clé secrète de l\'application Meta (vérifie la signature des notifications)' ) . '</td></tr>
	</table>';

PopTable( 'footer' );

echo '<br /><div class="center">' . SubmitButton( 'Enregistrer et tester la connexion' ) . '</div></form>';

// Templates.
$templates = DBGet( "SELECT NAME,LANGUAGE,CATEGORY,BODY,PARAMS
	FROM whatsapp_templates
	WHERE SCHOOL_ID='" . UserSchool() . "'
	ORDER BY NAME,LANGUAGE",
	[ 'BODY' => function( $value ) { return nl2br( htmlspecialchars( $value, ENT_QUOTES ) ); } ] );

echo '<br />';

DrawHeader(
	'<b>Modèles de message approuvés par Meta</b>',
	'<a href="' . URLEscape( 'Modules.php?modname=' . $_REQUEST['modname'] . '&modfunc=sync' ) . '">Actualiser la liste</a>'
);

ListOutput(
	$templates,
	[ 'NAME' => 'Nom', 'LANGUAGE' => 'Langue', 'CATEGORY' => 'Catégorie', 'BODY' => 'Texte', 'PARAMS' => 'Variables' ],
	'Modèle',
	'Modèles',
	[],
	[],
	[ 'save' => false, 'search' => false ]
);

echo '<p class="size-1">WhatsApp exige un modèle approuvé pour écrire à un parent qui n\'a pas envoyé de message à l\'école dans les dernières 24 heures.
	Créez vos modèles dans le gestionnaire WhatsApp de Meta (ex. « Bonjour {{1}}, votre enfant {{2}} était absent aujourd\'hui. {{3}} »), puis actualisez la liste.</p>';
