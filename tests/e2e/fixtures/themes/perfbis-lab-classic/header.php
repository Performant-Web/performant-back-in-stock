<?php
/**
 * Test-only classic theme: the header, so WordPress needs no theme-compat file.
 *
 * @package Performant\BackInStock
 */

?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
