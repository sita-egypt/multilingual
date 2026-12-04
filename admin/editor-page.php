<?php
/**
 * Visual translation editor screen.
 *
 * @package MultiLingual
 * @var array $config Editor configuration (see MLG_Editor::maybe_render_editor()).
 */

defined( 'ABSPATH' ) || exit;
?><!DOCTYPE html>
<html <?php echo 'lang="' . esc_attr( str_replace( '_', '-', get_user_locale() ) ) . '"'; ?>>
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title><?php esc_html_e( 'Translation Editor', 'multilingual' ); ?> &lsaquo; <?php echo esc_html( get_bloginfo( 'name' ) ); ?></title>
	<link rel="stylesheet" href="<?php echo esc_url( includes_url( 'css/dashicons.min.css' ) ); ?>">
	<link rel="stylesheet" href="<?php echo esc_url( MLG_URL . 'assets/css/editor.css?ver=' . MLG_VERSION ); ?>">
</head>
<body class="mlg-editor-body">
<div id="mlg-editor">
	<aside class="mlg-sidebar">
		<header class="mlg-topbar">
			<a class="mlg-close" id="mlg-close" href="<?php echo esc_url( $config['url'] ); ?>" title="<?php esc_attr_e( 'Close the editor', 'multilingual' ); ?>"><span class="dashicons dashicons-no-alt"></span></a>
			<a class="mlg-icon-btn" href="<?php echo esc_url( $config['settingsUrl'] ); ?>" target="_blank" title="<?php esc_attr_e( 'Settings', 'multilingual' ); ?>"><span class="dashicons dashicons-admin-generic"></span></a>
			<span class="mlg-status" id="mlg-status" role="status" aria-live="polite"></span>
			<button type="button" class="mlg-save" id="mlg-save" disabled><?php esc_html_e( 'Save', 'multilingual' ); ?></button>
		</header>

		<nav class="mlg-tabs" role="tablist">
			<button type="button" role="tab" class="mlg-tab is-active" data-tab="page" aria-selected="true"><?php esc_html_e( 'Translation Editor', 'multilingual' ); ?></button>
			<button type="button" role="tab" class="mlg-tab" data-tab="strings" aria-selected="false"><?php esc_html_e( 'String Translation', 'multilingual' ); ?></button>
		</nav>

		<div class="mlg-scroll">
			<section class="mlg-panel is-active" data-panel="page">
				<label class="mlg-label" for="mlg-view-lang"><?php esc_html_e( 'View website in', 'multilingual' ); ?></label>
				<select id="mlg-view-lang" class="mlg-input"></select>
				<div class="mlg-progress" id="mlg-progress" hidden></div>

				<label class="mlg-label" for="mlg-string-filter"><?php esc_html_e( 'Strings on this page', 'multilingual' ); ?></label>
				<input type="search" id="mlg-string-filter" class="mlg-input" placeholder="<?php esc_attr_e( 'Filter strings…', 'multilingual' ); ?>">
				<select id="mlg-string-select" class="mlg-input"></select>
				<div class="mlg-row mlg-nav">
					<span class="mlg-count" id="mlg-count"></span>
					<button type="button" class="mlg-icon-btn" id="mlg-undo" title="<?php esc_attr_e( 'Undo last save', 'multilingual' ); ?>" disabled><span class="dashicons dashicons-undo"></span></button>
					<button type="button" class="mlg-icon-btn" id="mlg-redo" title="<?php esc_attr_e( 'Redo', 'multilingual' ); ?>" disabled><span class="dashicons dashicons-redo"></span></button>
					<button type="button" class="mlg-icon-btn" id="mlg-prev" title="<?php esc_attr_e( 'Previous string', 'multilingual' ); ?>"><span class="dashicons dashicons-arrow-up-alt2"></span></button>
					<button type="button" class="mlg-icon-btn" id="mlg-next" title="<?php esc_attr_e( 'Next string', 'multilingual' ); ?>"><span class="dashicons dashicons-arrow-down-alt2"></span></button>
				</div>

				<label class="mlg-label" for="mlg-view-as"><?php esc_html_e( 'View website as', 'multilingual' ); ?></label>
				<select id="mlg-view-as" class="mlg-input">
					<option value=""><?php esc_html_e( 'Current user', 'multilingual' ); ?></option>
					<option value="guest"><?php esc_html_e( 'Logged out visitor', 'multilingual' ); ?></option>
				</select>
			</section>

			<section class="mlg-panel" data-panel="strings">
				<label class="mlg-label" for="mlg-search"><?php esc_html_e( 'Search all strings', 'multilingual' ); ?></label>
				<input type="search" id="mlg-search" class="mlg-input" placeholder="<?php esc_attr_e( 'Type to search…', 'multilingual' ); ?>">
				<div class="mlg-row">
					<select id="mlg-search-status" class="mlg-input">
						<option value="all"><?php esc_html_e( 'All strings', 'multilingual' ); ?></option>
						<option value="untranslated"><?php esc_html_e( 'Untranslated', 'multilingual' ); ?></option>
						<option value="translated"><?php esc_html_e( 'Translated', 'multilingual' ); ?></option>
						<option value="machine"><?php esc_html_e( 'Machine translated', 'multilingual' ); ?></option>
					</select>
					<select id="mlg-search-lang" class="mlg-input"></select>
				</div>
				<ul class="mlg-results" id="mlg-results"></ul>
				<button type="button" class="mlg-link-btn" id="mlg-more" hidden><?php esc_html_e( 'Load more', 'multilingual' ); ?></button>
				<p class="mlg-hint"><a href="<?php echo esc_url( $config['stringsUrl'] ); ?>" target="_blank"><?php esc_html_e( 'Open the full strings table (bulk edit, import / export)', 'multilingual' ); ?></a></p>
			</section>

			<section class="mlg-form" id="mlg-form" hidden>
				<div class="mlg-field">
					<div class="mlg-label"><?php esc_html_e( 'From original string', 'multilingual' ); ?></div>
					<textarea id="mlg-original" class="mlg-input" readonly rows="2"></textarea>
					<div class="mlg-meta"><span id="mlg-type"></span></div>
					<p class="mlg-block-hint" id="mlg-block-hint" hidden></p>
				</div>
				<div id="mlg-targets"></div>
			</section>
			<p class="mlg-empty" id="mlg-empty"><?php esc_html_e( 'Hover any text in the page and click the pencil, or pick a string above.', 'multilingual' ); ?></p>
		</div>
	</aside>

	<main class="mlg-preview">
		<div class="mlg-loading" id="mlg-loading"><?php esc_html_e( 'Loading…', 'multilingual' ); ?></div>
		<iframe id="mlg-frame" title="<?php esc_attr_e( 'Page preview', 'multilingual' ); ?>"></iframe>
	</main>
</div>
<script>window.mlgEditor = <?php echo wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP ); ?>;</script>
<script src="<?php echo esc_url( MLG_URL . 'assets/js/editor.js?ver=' . MLG_VERSION ); ?>"></script>
</body>
</html>
