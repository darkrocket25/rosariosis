<?php
/**
 * WhatsApp: send a message to parents
 *
 * Recipients: a class, students absent on a date, or the whole school.
 * Message: an approved template (with variables) or free text (24-hour window only).
 *
 * @package RosarioSIS
 * @subpackage modules
 */

require_once 'modules/WhatsApp/includes/WhatsApp.fnc.php';

if ( file_exists( 'modules/Bulletin_RDC/includes/BulletinRDC.fnc.php' ) )
{
	// Classes with sections (1ère A, 1ère B).
	require_once 'modules/Bulletin_RDC/includes/BulletinRDC.fnc.php';
}

DrawHeader( ProgramTitle() );

$account = WhatsAppAccount();

if ( ! $account )
{
	echo ErrorMessage( [ 'Le compte WhatsApp de l\'école n\'est pas configuré. Allez dans WhatsApp > Compte WhatsApp de l\'école.' ], 'warning' );

	return;
}

// Classes.
if ( function_exists( 'DRCClassOptions' ) )
{
	$class_options = DRCClassOptions();
}
else
{
	$class_options = [];

	foreach ( DBGet( "SELECT ID,TITLE FROM school_gradelevels
		WHERE SCHOOL_ID='" . UserSchool() . "'
		ORDER BY SORT_ORDER IS NULL,SORT_ORDER,TITLE" ) as $grade )
	{
		$class_options[ $grade['ID'] ] = $grade['TITLE'];
	}
}

$templates = [];

foreach ( DBGet( "SELECT ID,NAME,LANGUAGE,BODY,PARAMS
	FROM whatsapp_templates
	WHERE SCHOOL_ID='" . UserSchool() . "'
	ORDER BY NAME,LANGUAGE" ) as $template )
{
	$templates[ $template['ID'] ] = $template;
}

// Read the form. $_REQUEST is SQL-escaped: use $_POST for message text.
$target = isset( $_REQUEST['target'] ) && in_array( $_REQUEST['target'], [ 'class', 'absent', 'school' ] ) ?
	$_REQUEST['target'] : 'class';

$class = isset( $_REQUEST['class'] ) && isset( $class_options[ $_REQUEST['class'] ] ) ?
	$_REQUEST['class'] : (string) key( $class_options );

$absent_date = ! empty( $_REQUEST['absent_date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $_REQUEST['absent_date'] ) ?
	$_REQUEST['absent_date'] : DBDate();

$template_id = isset( $_REQUEST['template_id'] ) && ( isset( $templates[ $_REQUEST['template_id'] ] ) || $_REQUEST['template_id'] === 'text' ) ?
	$_REQUEST['template_id'] : (string) key( $templates );

$template = $template_id && $template_id !== 'text' ? $templates[ $template_id ] : null;

$params = [];

if ( $template )
{
	for ( $i = 1; $i <= (int) $template['PARAMS']; $i++ )
	{
		$params[] = (string) issetVal( $_POST['params'][ $i ], '' );
	}
}
elseif ( $template_id === 'text' )
{
	$params = [ (string) issetVal( $_POST['free_text'], '' ) ];
}

/**
 * Student IDs for the chosen recipients.
 */
$get_student_ids = function() use ( $target, $class, $absent_date )
{
	if ( $target === 'absent' )
	{
		return WhatsAppAbsentStudents( $absent_date );
	}

	$where_sql = '';

	if ( $target === 'class' )
	{
		$parts = explode( '|', $class, 2 );

		$where_sql = " AND se.GRADE_ID='" . (int) $parts[0] . "'";

		$section_column = function_exists( 'DRCFieldColumn' ) ? DRCFieldColumn( 'Class Section' ) : '';

		if ( isset( $parts[1] ) && $section_column )
		{
			$where_sql .= $parts[1] === '' ?
				" AND COALESCE(LENGTH(TRIM(s." . $section_column . ")),0)=0" :
				" AND UPPER(TRIM(s." . $section_column . "))='" . DBEscapeString( $parts[1] ) . "'";
		}
	}

	return array_column( DBGet( "SELECT s.STUDENT_ID
		FROM students s,student_enrollment se
		WHERE se.STUDENT_ID=s.STUDENT_ID
		AND se.SYEAR='" . UserSyear() . "'
		AND se.SCHOOL_ID='" . UserSchool() . "'
		AND se.START_DATE<=CURRENT_DATE
		AND (se.END_DATE IS NULL OR se.END_DATE>=CURRENT_DATE)" . $where_sql ), 'STUDENT_ID' );
};

if ( in_array( $_REQUEST['modfunc'], [ 'preview', 'send' ] ) )
{
	if ( ! $template && $template_id !== 'text' )
	{
		$error[] = 'Choisissez un modèle de message.';
	}
	elseif ( $template_id === 'text' && trim( $params[0] ) === '' )
	{
		$error[] = 'Le message est vide.';
	}
	else
	{
		$student_ids = $get_student_ids();

		$recipients = WhatsAppRecipients( $student_ids );

		$students_with_phone = array_unique( array_column( $recipients, 'STUDENT_ID' ) );

		$without_phone = count( $student_ids ) - count( $students_with_phone );

		if ( ! $recipients )
		{
			$error[] = 'Aucun parent avec un numéro WhatsApp pour ces élèves (' . count( $student_ids ) . ' élève(s)).';
		}
		elseif ( $_REQUEST['modfunc'] === 'send'
			&& AllowEdit()
			&& ! empty( $_POST['confirm'] ) )
		{
			$result = WhatsAppSend( $account, $recipients, $template, $params );

			if ( $result['sent'] )
			{
				$note[] = button( 'check' ) . '&nbsp;' . $result['sent'] . ' message(s) envoyé(s).';
			}

			if ( $result['failed'] )
			{
				$error[] = $result['failed'] . ' message(s) en échec. Voir le détail dans <a href="' .
					URLEscape( 'Modules.php?modname=WhatsApp/History.php' ) . '">Historique des envois</a>.';
			}

			$_REQUEST['modfunc'] = false;
		}
	}

	if ( ! empty( $error ) )
	{
		$_REQUEST['modfunc'] = false;
	}
}

echo ErrorMessage( isset( $error ) ? $error : [] );
echo ErrorMessage( isset( $note ) ? $note : [], 'note' );

// Hidden fields to carry the form to the next step.
$hidden = function() use ( $target, $class, $absent_date, $template_id, $template, $params )
{
	$html = '';

	foreach ( [ 'target' => $target, 'class' => $class, 'absent_date' => $absent_date, 'template_id' => $template_id ] as $name => $value )
	{
		$html .= '<input type="hidden" name="' . $name . '" value="' . AttrEscape( $value ) . '" />';
	}

	foreach ( $params as $i => $param )
	{
		$html .= $template ?
			'<input type="hidden" name="params[' . ( $i + 1 ) . ']" value="' . AttrEscape( $param ) . '" />' :
			'<input type="hidden" name="free_text" value="' . AttrEscape( $param ) . '" />';
	}

	return $html;
};

if ( $_REQUEST['modfunc'] === 'preview' )
{
	$target_label = $target === 'class' ? 'Classe ' . $class_options[ $class ] :
		( $target === 'absent' ? 'Élèves absents le ' . date( 'd/m/Y', strtotime( $absent_date ) ) : 'Toute l\'école' );

	echo '<form action="' . URLEscape( 'Modules.php?modname=' . $_REQUEST['modname'] . '&modfunc=send' ) . '" method="POST">';

	echo $hidden() . '<input type="hidden" name="confirm" value="1" />';

	DrawHeader(
		'<b>' . htmlspecialchars( $target_label, ENT_QUOTES ) . '</b> : ' . count( $recipients ) . ' message(s) à envoyer' .
		( $without_phone > 0 ? ' · <span style="color:#b36b00">' . $without_phone . ' élève(s) sans numéro de parent</span>' : '' ),
		SubmitButton( 'Envoyer ' . count( $recipients ) . ' message(s)' )
	);

	DrawHeader(
		'<a href="' . URLEscape( 'Modules.php?modname=' . $_REQUEST['modname'] ) . '">« Modifier</a>' .
		( $template ? ' · Modèle : <b>' . htmlspecialchars( $template['NAME'], ENT_QUOTES ) . '</b>' : ' · Texte libre' )
	);

	$list = [];

	foreach ( $recipients as $recipient )
	{
		$filled = array_map( function( $param ) use ( $recipient )
		{
			return WhatsAppFillPlaceholders( $param, $recipient );
		}, $params );

		$list[] = [
			'STUDENT' => htmlspecialchars( $recipient['STUDENT_NAME'] . ( $recipient['CLASS'] ? ' (' . $recipient['CLASS'] . ')' : '' ), ENT_QUOTES ),
			'PARENT' => htmlspecialchars( $recipient['PARENT_NAME'], ENT_QUOTES ),
			'PHONE' => '+' . $recipient['PHONE'],
			'MESSAGE' => nl2br( htmlspecialchars( WhatsAppRenderText( $template, $filled ), ENT_QUOTES ) ),
		];
	}

	$list = array_combine( range( 1, count( $list ) ), $list );

	ListOutput(
		$list,
		[ 'STUDENT' => 'Élève', 'PARENT' => 'Parent', 'PHONE' => 'WhatsApp', 'MESSAGE' => 'Message' ],
		'Message',
		'Messages',
		[],
		[],
		[ 'save' => false, 'search' => false ]
	);

	echo '<div class="center">' . SubmitButton( 'Envoyer ' . count( $recipients ) . ' message(s)' ) . '</div></form>';
}

if ( ! $_REQUEST['modfunc'] )
{
	if ( $account['DISPLAY_PHONE'] )
	{
		DrawHeader( 'Envoi depuis : <b>' . htmlspecialchars( $account['VERIFIED_NAME'] . ' ' . $account['DISPLAY_PHONE'], ENT_QUOTES ) . '</b>' );
	}

	$template_options = [];

	foreach ( $templates as $id => $tpl )
	{
		$template_options[ $id ] = $tpl['NAME'] . ' (' . $tpl['LANGUAGE'] . ')';
	}

	$template_options['text'] = 'Texte libre (seulement si le parent a écrit à l\'école dans les dernières 24 h)';

	// Choose the message first: its variables depend on the template.
	echo '<form action="' . URLEscape( 'Modules.php?modname=' . $_REQUEST['modname'] ) . '" method="GET">';
	echo '<input type="hidden" name="modname" value="' . AttrEscape( $_REQUEST['modname'] ) . '" />';

	DrawHeader(
		'<label>Message ' . SelectInput( $template_id, 'template_id', '', $template_options, false, 'autocomplete="off"', false ) . '</label> ' .
		Buttons( 'Choisir' )
	);

	echo '</form>';

	echo '<form action="' . URLEscape( 'Modules.php?modname=' . $_REQUEST['modname'] . '&modfunc=preview' ) . '" method="POST">';

	echo '<input type="hidden" name="template_id" value="' . AttrEscape( $template_id ) . '" />';

	echo '<br />';

	PopTable( 'header', 'Destinataires : les parents / tuteurs' );

	echo '<table class="cellpadding-5">
		<tr><td><label><input type="radio" name="target" value="class"' . ( $target === 'class' ? ' checked' : '' ) . ' /> Une classe : </label>' .
			SelectInput( $class, 'class', '', $class_options, false, '', false ) . '</td></tr>
		<tr><td><label><input type="radio" name="target" value="absent"' . ( $target === 'absent' ? ' checked' : '' ) . ' /> Élèves absents le </label>
			<input type="date" name="absent_date" value="' . AttrEscape( $absent_date ) . '" /></td></tr>
		<tr><td><label><input type="radio" name="target" value="school"' . ( $target === 'school' ? ' checked' : '' ) . ' /> Toute l\'école</label></td></tr>
		</table>';

	PopTable( 'footer' );

	echo '<br />';

	PopTable( 'header', 'Message' );

	echo '<table class="cellpadding-5">';

	if ( $template )
	{
		echo '<tr><td><div style="background:#e7f7e2;border-radius:6px;padding:8px;max-width:40em">' .
			nl2br( htmlspecialchars( $template['BODY'], ENT_QUOTES ) ) . '</div></td></tr>';

		for ( $i = 1; $i <= (int) $template['PARAMS']; $i++ )
		{
			$default = issetVal( $params[ $i - 1 ], '' );

			if ( $default === '' && $i === 1 )
			{
				$default = '{parent}';
			}
			elseif ( $default === '' && $i === 2 )
			{
				$default = '{eleve}';
			}

			echo '<tr><td><input type="text" name="params[' . $i . ']" value="' . AttrEscape( $default ) . '" size="50" maxlength="1000" required />' .
				'<br /><label>Variable {{' . $i . '}}</label></td></tr>';
		}
	}
	elseif ( $template_id === 'text' )
	{
		echo '<tr><td><textarea name="free_text" rows="5" cols="60" maxlength="4000" required>' .
			htmlspecialchars( issetVal( $params[0], '' ), ENT_QUOTES ) . '</textarea></td></tr>';
	}

	echo '</table>';

	echo '<p class="size-1">Remplacements automatiques pour chaque parent : <code>{parent}</code>, <code>{eleve}</code>,
		<code>{classe}</code>, <code>{ecole}</code>, <code>{date}</code>.</p>';

	if ( ! $templates )
	{
		echo '<p style="color:#b36b00">Aucun modèle approuvé. Créez-en un dans le gestionnaire WhatsApp de Meta,
			puis actualisez la liste dans « Compte WhatsApp de l\'école ».</p>';
	}

	PopTable( 'footer' );

	echo '<br /><div class="center">' . SubmitButton( 'Aperçu avant envoi' ) . '</div></form>';
}
