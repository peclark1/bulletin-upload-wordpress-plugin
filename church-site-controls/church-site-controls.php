<?php
/**
 * Plugin Name: Church Site Controls
 * Description: Reversible Kadence appearance, menu and hero edits for authorized parish installations.
 * Version: 0.7.1-dev1
 * Requires at least: 6.9
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 */
if (!defined('ABSPATH')) { exit; }
require_once __DIR__ . '/includes/class-csc-hero.php';
require_once __DIR__ . '/includes/class-csc-global.php';
require_once __DIR__ . '/includes/class-csc-navigation.php';
require_once __DIR__ . '/includes/class-csc-controls.php';
require_once __DIR__ . '/includes/class-csc-mega-navigation.php';
require_once __DIR__ . '/includes/class-csc-page-polish.php';
require_once __DIR__ . '/includes/class-csc-promotions-preview.php';
require_once __DIR__ . '/includes/class-csc-parish-promotions.php';
require_once __DIR__ . '/includes/class-csc-promotion-abilities.php';
require_once __DIR__ . '/includes/class-csc-alert-rules.php';
require_once __DIR__ . '/includes/class-csc-parish-alerts.php';
require_once __DIR__ . '/includes/class-csc-alert-flocknote.php';
require_once __DIR__ . '/includes/class-csc-alert-automatic.php';
require_once __DIR__ . '/includes/class-csc-parish-highlights.php';
register_deactivation_hook(__FILE__,array('CSC_Alert_Flocknote','deactivate'));
add_action('wp_abilities_api_categories_init', array('CSC_Controls', 'register_category'));
add_action('wp_abilities_api_init', array('CSC_Controls', 'register_abilities'));

