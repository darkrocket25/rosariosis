<?php
/**
 * WhatsApp module menu entries
 * Each school connects its own WhatsApp Business account (Meta WhatsApp Cloud API).
 *
 * @package RosarioSIS
 * @subpackage modules
 */

$menu['WhatsApp']['admin'] = [
	'title' => 'WhatsApp',
	'default' => 'WhatsApp/Send.php',
	'WhatsApp/Send.php' => 'Envoyer un message',
	'WhatsApp/History.php' => 'Historique des envois',
	1 => _( 'Setup' ),
	'WhatsApp/Settings.php' => 'Compte WhatsApp de l\'école',
] + issetVal( $menu['WhatsApp']['admin'], [] );

$menu['WhatsApp']['teacher'] = [
	'title' => 'WhatsApp',
	'default' => 'WhatsApp/Send.php',
	'WhatsApp/Send.php' => 'Envoyer un message',
	'WhatsApp/History.php' => 'Historique des envois',
] + issetVal( $menu['WhatsApp']['teacher'], [] );
