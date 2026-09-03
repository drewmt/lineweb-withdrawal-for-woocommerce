<?php
/** Validate the actual staged package before creating an installable archive. */

$root = isset( $argv[1] ) ? realpath( $argv[1] ) : false;
if ( ! $root || ! is_dir( $root ) ) {
	fwrite( STDERR, "Usage: php tools/check-release.php <staged-plugin-directory>\n" );
	exit( 1 );
}

$errors = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	$path = substr( $file->getPathname(), strlen( $root ) + 1 );
	if ( ! preg_match( '~^(?:lineweb-withdrawal-for-woocommerce\.php|uninstall\.php|readme\.txt|CHANGELOG\.md|LICENSE|includes/class-lwfw-[a-z-]+\.php|assets/css/(?:admin|public)\.css)$~', $path ) ) {
		$errors[] = 'Unexpected release file: ' . $path;
	}
	if ( 'php' !== $file->getExtension() ) {
		continue;
	}
	$source = file_get_contents( $file->getPathname() );
	preg_match_all( '/\b(?:class|interface|trait)\s+([a-zA-Z_][a-zA-Z0-9_]*)/', $source, $classes );
	foreach ( $classes[1] as $name ) {
		if ( 0 !== strpos( $name, 'LWFW_' ) ) {
			$errors[] = 'Unexpected public class prefix: ' . $name;
		}
	}
	preg_match_all( '/\badd_shortcode\(\s*[\'\"]([^\'\"]+)[\'\"]/', $source, $shortcodes );
	foreach ( $shortcodes[1] as $name ) {
		if ( 0 !== strpos( $name, 'lwfw_' ) ) {
			$errors[] = 'Unexpected shortcode prefix: ' . $name;
		}
	}
}

foreach ( array( 'lineweb-withdrawal-for-woocommerce.php', 'readme.txt', 'LICENSE', 'includes/class-lwfw-frontend.php' ) as $required ) {
	if ( ! is_file( $root . '/' . $required ) ) {
		$errors[] = 'Missing release file: ' . $required;
	}
}

if ( $errors ) {
	fwrite( STDERR, implode( "\n", $errors ) . "\n" );
	exit( 1 );
}

echo "Release file and prefix checks passed.\n";
