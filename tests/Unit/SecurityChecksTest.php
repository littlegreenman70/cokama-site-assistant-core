<?php
/**
 * Ported security check helper tests.
 *
 * @package Cokama\SiteAssistant\Core\Tests\Unit
 */

namespace Cokama\SiteAssistant\Core\Tests\Unit;

use Cokama\SiteAssistant\Core\Checks\Security\LoginProtectionCheck;
use Cokama\SiteAssistant\Core\Checks\Security\SecurityKeysCheck;
use Cokama\SiteAssistant\Core\Checks\Security\Support\PhpEol;

final class SecurityChecksTest extends UnitTestCase {

	public function test_security_keys_problems_detects_missing_default_weak_and_duplicate() {
		$good = array();
		foreach ( SecurityKeysCheck::KEYS as $i => $key ) {
			$good[ $key ] = str_repeat( chr( 65 + $i ), 40 );
		}
		$clean = SecurityKeysCheck::problems( $good );
		$this->assertEmpty( array_merge( $clean['missing'], $clean['default'], $clean['weak'], $clean['duplicate'] ) );

		$bad                  = $good;
		$bad['AUTH_KEY']      = '';
		$bad['NONCE_KEY']     = 'put your unique phrase here';
		$bad['LOGGED_IN_KEY'] = 'short';
		$bad['AUTH_SALT']     = $good['NONCE_SALT'];
		$problems             = SecurityKeysCheck::problems( $bad );
		$this->assertSame( array( 'AUTH_KEY' ), $problems['missing'] );
		$this->assertSame( array( 'NONCE_KEY' ), $problems['default'] );
		$this->assertSame( array( 'LOGGED_IN_KEY' ), $problems['weak'] );
		$this->assertContains( 'AUTH_SALT', $problems['duplicate'] );
		$this->assertContains( 'NONCE_SALT', $problems['duplicate'] );
	}

	public function test_login_protection_detects_known_plugins_by_folder() {
		$active = array( 'akismet/akismet.php', 'wordfence/wordfence.php', 'two-factor/two-factor.php' );
		$found  = LoginProtectionCheck::detect( $active, LoginProtectionCheck::KNOWN );
		$this->assertSame( array( 'Wordfence', 'Two Factor' ), $found );
		$this->assertSame( array(), LoginProtectionCheck::detect( array( 'akismet/akismet.php' ), LoginProtectionCheck::KNOWN ) );
	}

	public function test_php_eol_classification() {
		$this->assertSame( 'critical', PhpEol::classify( '7.4.33', '2026-12-15' ) );
		$this->assertSame( 'critical', PhpEol::classify( '8.1.20', '2026-12-15' ) );
		$this->assertSame( 'recommended', PhpEol::classify( '8.2.20', '2026-12-15' ) );
		$this->assertSame( 'good', PhpEol::classify( '8.4.1', '2026-12-15' ) );
		$this->assertSame( 'critical', PhpEol::classify( '5.6.40', '2026-12-15' ) );
		$this->assertSame( 'good', PhpEol::classify( '8.9.0', '2026-12-15' ) );
	}
}
