<?php
/**
 * Fail when a class under vendor-prefixed/ uses a namespace or class prefix
 * other than this plugin's Strauss prefix.
 *
 * Usage: php bin/check-prefixed-namespace.php vendor-prefixed <namespace> <class-prefix>
 *
 * @package Cokama\SiteAssistant
 */

$target    = isset( $argv[1] ) ? rtrim( $argv[1], '/' ) : 'vendor-prefixed';
$namespace = isset( $argv[2] ) ? trim( $argv[2], '\\' ) . '\\' : 'Cokama\\SiteAssistant\\Vendor\\';
$prefix    = isset( $argv[3] ) ? $argv[3] : 'Cokama_SiteAssistant_Vendor_';

if ( ! is_dir( $target ) ) {
	fwrite( STDERR, "Missing {$target}\n" );
	exit( 1 );
}

$problems = array();
$files    = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator( $target, FilesystemIterator::SKIP_DOTS )
);
foreach ( $files as $file ) {
	if ( 'php' !== strtolower( $file->getExtension() ) ) {
		continue;
	}
	$path = $file->getPathname();
	$code = (string) file_get_contents( $path );
	if ( ! preg_match_all( '/^\s*(?:(?:final|abstract|readonly)\s+)*(?:class|interface|trait)\s+([A-Za-z_][A-Za-z0-9_]*)/m', $code, $matches ) ) {
		continue;
	}
	$file_ns = '';
	if ( preg_match( '/^\s*namespace\s+([^;]+);/m', $code, $ns ) ) {
		$file_ns = trim( $ns[1] );
	}
	foreach ( $matches[1] as $class ) {
		$allowed = false;
		if ( '' !== $file_ns ) {
			$allowed = 0 === strpos( $file_ns . '\\', $namespace );
		} else {
			$allowed = 0 === strpos( $class, $prefix );
		}
		if ( ! $allowed ) {
			$fqcn = '' !== $file_ns ? $file_ns . '\\' . $class : $class;
			$problems[] = $fqcn . ' in ' . $path;
		}
	}
}

if ( ! empty( $problems ) ) {
	fwrite( STDERR, "Classes outside the prefixed vendor namespace:\n" . implode( "\n", $problems ) . "\n" );
	exit( 1 );
}

echo "Prefixed namespace check passed.\n";
