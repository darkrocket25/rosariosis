<?php
/**
 * WhatsApp: messages sent, with delivery status
 *
 * @package RosarioSIS
 * @subpackage modules
 */

require_once 'modules/WhatsApp/includes/WhatsApp.fnc.php';

DrawHeader( ProgramTitle() );

$labels = WhatsAppStatusLabels();

$status = isset( $_REQUEST['status'] ) && isset( $labels[ $_REQUEST['status'] ] ) ? $_REQUEST['status'] : '';

$days = isset( $_REQUEST['days'] ) && in_array( (int) $_REQUEST['days'], [ 1, 7, 30, 365 ] ) ? (int) $_REQUEST['days'] : 7;

echo '<form action="' . URLEscape( 'Modules.php?modname=' . $_REQUEST['modname'] ) . '" method="GET">';
echo '<input type="hidden" name="modname" value="' . AttrEscape( $_REQUEST['modname'] ) . '" />';

DrawHeader(
	'<label>Période ' . SelectInput( $days, 'days', '', [ 1 => 'Aujourd\'hui', 7 => '7 derniers jours', 30 => '30 derniers jours', 365 => '12 derniers mois' ], false, '', false ) . '</label> ' .
	'<label>Statut ' . SelectInput( $status, 'status', '', $labels, 'Tous', '', false ) . '</label> ' .
	Buttons( 'Afficher' )
);

echo '</form>';

$counts = DBGet( "SELECT STATUS,COUNT(*) AS TOTAL
	FROM whatsapp_messages
	WHERE SCHOOL_ID='" . UserSchool() . "'
	AND CREATED_AT>=CURRENT_TIMESTAMP - INTERVAL '" . $days . " days'
	GROUP BY STATUS", [], [ 'STATUS' ] );

$summary = [];

foreach ( $labels as $code => $label )
{
	$summary[] = $label . ' : <b>' . ( isset( $counts[ $code ][1]['TOTAL'] ) ? $counts[ $code ][1]['TOTAL'] : 0 ) . '</b>';
}

DrawHeader( implode( ' · ', $summary ) );

$messages = DBGet( "SELECT m.CREATED_AT,m.STATUS,m.PHONE,m.TEMPLATE_NAME,m.BODY,m.ERROR,
	s.FIRST_NAME,s.LAST_NAME,
	(SELECT CONCAT(NULLIF(p.FIRST_NAME,'-'),' ',p.LAST_NAME) FROM people p WHERE p.PERSON_ID=m.PERSON_ID) AS PARENT_NAME
	FROM whatsapp_messages m
	LEFT JOIN students s ON s.STUDENT_ID=m.STUDENT_ID
	WHERE m.SCHOOL_ID='" . UserSchool() . "'
	AND m.CREATED_AT>=CURRENT_TIMESTAMP - INTERVAL '" . $days . " days'" .
	( $status ? " AND m.STATUS='" . $status . "'" : '' ) . "
	ORDER BY m.CREATED_AT DESC
	LIMIT 1000",
	[
		'CREATED_AT' => function( $value ) { return date( 'd/m/Y H:i', strtotime( $value ) ); },
		'STATUS' => function( $value )
		{
			global $THIS_RET;

			$labels = WhatsAppStatusLabels();

			$color = $value === 'failed' ? '#c00' : ( $value === 'read' ? '#1a7f37' : '#333' );

			return '<span style="color:' . $color . '">' . issetVal( $labels[ $value ], $value ) . '</span>' .
				( $THIS_RET['ERROR'] ? '<br /><span class="size-1" style="color:#c00">' . htmlspecialchars( $THIS_RET['ERROR'], ENT_QUOTES ) . '</span>' : '' );
		},
		'FIRST_NAME' => function( $value )
		{
			global $THIS_RET;

			return htmlspecialchars( trim( $value . ' ' . mb_strtoupper( (string) $THIS_RET['LAST_NAME'] ) ), ENT_QUOTES );
		},
		'PHONE' => function( $value )
		{
			global $THIS_RET;

			return htmlspecialchars( trim( (string) $THIS_RET['PARENT_NAME'] ), ENT_QUOTES ) . '<br />+' . htmlspecialchars( $value, ENT_QUOTES );
		},
		'BODY' => function( $value ) { return nl2br( htmlspecialchars( (string) $value, ENT_QUOTES ) ); },
	]
);

ListOutput(
	$messages,
	[
		'CREATED_AT' => 'Date',
		'STATUS' => 'Statut',
		'FIRST_NAME' => 'Élève',
		'PHONE' => 'Parent',
		'BODY' => 'Message',
	],
	'Message',
	'Messages',
	[],
	[],
	[ 'search' => false ]
);

echo '<p class="size-1">« Reçu » et « Lu » s\'affichent si le webhook est configuré (WhatsApp &gt; Compte WhatsApp de l\'école).</p>';
