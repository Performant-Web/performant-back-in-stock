<?php
/**
 * Test-only: every wp_mail() fails, as with a broken mail setup. tests/ never ships (.distignore).
 * tests/e2e/status-header.spec.ts copies this into mu-plugins and removes it afterwards.
 *
 * @package Performant\BackInStock
 */

add_filter( 'pre_wp_mail', '__return_false' );
