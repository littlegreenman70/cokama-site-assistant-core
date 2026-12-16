<?php
/**
 * Unit tests for schema validation, allow-list resolution and capabilities.
 *
 * @package Cokama\SiteAssistant\Core\Tests\Unit
 */

namespace Cokama\SiteAssistant\Core\Tests\Unit;

use Brain\Monkey\Functions;
use Cokama\SiteAssistant\Core\Abilities\AllowList;
use Cokama\SiteAssistant\Core\Abilities\Capabilities;
use Cokama\SiteAssistant\Core\Abilities\SchemaValidator;
use Cokama\SiteAssistant\Core\Settings;

final class AbilitiesCoreTest extends UnitTestCase {

	public function test_schema_validator_accepts_valid_object() {
		$schema = array(
			'type'                 => 'object',
			'properties'           => array(
				'post_id' => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'status'  => array(
					'type' => 'string',
					'enum' => array( 'publish', 'draft' ),
				),
			),
			'required'             => array( 'post_id' ),
			'additionalProperties' => false,
		);
		$this->assertSame( array(), SchemaValidator::validate( array( 'post_id' => 5, 'status' => 'draft' ), $schema ) );
	}

	public function test_schema_validator_rejects_missing_required_and_extra_keys() {
		$schema = array(
			'type'                 => 'object',
			'properties'           => array( 'post_id' => array( 'type' => 'integer' ) ),
			'required'             => array( 'post_id' ),
			'additionalProperties' => false,
		);
		$errors = SchemaValidator::validate( array( 'post_id' => 5, 'evil' => 'x' ), $schema );
		$this->assertNotEmpty( $errors );
		$errors = SchemaValidator::validate( array( 'evil' => 'x' ), $schema );
		$this->assertNotEmpty( $errors );
	}

	public function test_schema_validator_rejects_wrong_types_enum_and_limits() {
		$this->assertNotEmpty( SchemaValidator::validate( '5', array( 'type' => 'integer' ) ) );
		$this->assertNotEmpty( SchemaValidator::validate( 'x', array( 'type' => 'string', 'enum' => array( 'a', 'b' ) ) ) );
		$this->assertNotEmpty( SchemaValidator::validate( 'toolong', array( 'type' => 'string', 'maxLength' => 4 ) ) );
		$this->assertNotEmpty( SchemaValidator::validate( 0, array( 'type' => 'integer', 'minimum' => 1 ) ) );
		$this->assertNotEmpty( SchemaValidator::validate( 'x', array( 'type' => 'array', 'items' => array( 'type' => 'integer' ) ) ) );
		$this->assertNotEmpty( SchemaValidator::validate( array( 'x' ), array( 'type' => 'array', 'items' => array( 'type' => 'integer' ) ) ) );
	}

	public function test_allow_list_has_exact_read_and_proposal_sets() {
		$this->assertCount( 11, AllowList::READ );
		$this->assertCount( 7, AllowList::PROPOSALS );
		$this->assertCount( 18, AllowList::shorts() );
		foreach ( AllowList::PROPOSALS as $short ) {
			$this->assertTrue( AllowList::is_proposal( $short ) );
		}
		foreach ( AllowList::READ as $short ) {
			$this->assertFalse( AllowList::is_proposal( $short ) );
		}
	}

	public function test_allow_list_resolves_three_name_forms_and_rejects_others() {
		$this->assertSame( 'read-content', AllowList::resolve( 'read-content' ) );
		$this->assertSame( 'read-content', AllowList::resolve( 'cokama-site-assistant-pro/read-content' ) );
		$this->assertSame( 'read-content', AllowList::resolve( 'wpab__cokama-site-assistant-pro__read-content' ) );
		$this->assertSame( '', AllowList::resolve( 'publish' ) );
		$this->assertSame( '', AllowList::resolve( 'wp_update_post' ) );
		$this->assertSame( '', AllowList::resolve( 'delete' ) );
		$this->assertSame( '', AllowList::resolve( '' ) );
	}

	public function test_every_ability_schema_forbids_extra_arguments() {
		$config = $this->config();
		foreach ( AllowList::schemas( $config ) as $short => $schema ) {
			$this->assertArrayHasKey( 'type', $schema, $short );
			$this->assertSame( false, $schema['additionalProperties'], $short );
			$this->assertNotEmpty( AllowList::description( $config, $short ), $short );
		}
	}

	public function test_allow_list_never_registers_outside_its_namespace() {
		$config = $this->config();
		foreach ( AllowList::schemas( $config ) as $short => $schema ) {
			$this->assertSame( 'cokama-site-assistant-pro/' . $short, AllowList::full_name( $short ) );
		}
	}

	public function test_settings_defaults_protect_private_content_and_editors() {
		$defaults = Settings::defaults();
		$this->assertTrue( $defaults['exclude_private'] );
		$this->assertFalse( $defaults['allow_editors'] );
		$this->assertSame( array(), $defaults['excluded_post_types'] );
	}

	public function test_admin_can_use_every_ability_and_editor_scope_is_limited() {
		$config = $this->config( array( 'prefix' => 'cokama_sap' ) );
		$admin  = 1;
		$editor = 2;
		Functions\when( 'get_post_types' )->justReturn( array( 'post' => 'post', 'page' => 'page' ) );
		Functions\when( 'get_post' )->justReturn(
			(object) array(
				'ID'            => 1,
				'post_type'     => 'attachment',
				'post_status'   => 'inherit',
				'post_password' => '',
			)
		);
		Functions\when( 'user_can' )->alias(
			static function ( $user_id, $cap ) use ( $admin ) {
				if ( (int) $user_id === $admin ) {
					return true;
				}
				return in_array( $cap, array( 'edit_posts', 'edit_pages' ), true );
			}
		);

		$this->assertTrue( Capabilities::can_use_ability( 'site-info', array(), $admin, $config ) );
		$this->assertTrue( Capabilities::can_use_ability( 'propose-image-resize', array( 'attachment_id' => 1 ), $admin, $config ) );
		$this->assertSame( 'capability', Capabilities::can_use_ability( 'list-content', array(), $editor, $config ) );

		$this->options['cokama_sap_settings'] = array( 'allow_editors' => true );
		$this->assertTrue( Capabilities::can_use_chat( $editor, $config ) );
		$this->assertTrue( Capabilities::can_use_ability( 'list-content', array(), $editor, $config ) );
		$this->assertSame( 'editor_scope', Capabilities::can_use_ability( 'site-info', array(), $editor, $config ) );
		$this->assertSame( 'editor_scope', Capabilities::can_use_ability( 'run-security-prompt', array( 'prompt' => 'malware' ), $editor, $config ) );
		$this->assertSame( 'editor_scope', Capabilities::can_use_ability( 'list-media', array(), $editor, $config ) );
		$this->assertSame( 'editor_scope', Capabilities::can_use_ability( 'propose-alt-text', array( 'attachment_id' => 1 ), $editor, $config ) );
		$this->assertSame( 'editor_scope', Capabilities::can_use_ability( 'propose-image-resize', array( 'attachment_id' => 1 ), $editor, $config ) );
	}

	public function test_privacy_excludes_private_password_and_excluded_types() {
		$config = $this->config();
		$post   = (object) array(
			'ID'            => 10,
			'post_type'     => 'post',
			'post_status'   => 'publish',
			'post_password' => '',
		);
		$this->assertTrue( Capabilities::post_visible( $post, $config ) );

		$private          = clone $post;
		$private->post_status = 'private';
		$this->assertFalse( Capabilities::post_visible( $private, $config ) );

		$password          = clone $post;
		$password->post_password = 'secret';
		$this->assertFalse( Capabilities::post_visible( $password, $config ) );

		$this->options['cokama_sai_settings'] = array( 'excluded_post_types' => array( 'post' ) );
		$this->assertFalse( Capabilities::post_visible( $post, $config ) );
	}

	public function test_post_capability_checks_post_type_and_object_capability() {
		$config = $this->config();
		$post   = (object) array(
			'ID'            => 10,
			'post_type'     => 'post',
			'post_status'   => 'publish',
			'post_password' => '',
		);
		Functions\when( 'get_post_types' )->justReturn( array( 'post' => 'post', 'page' => 'page' ) );
		Functions\when( 'get_post' )->alias(
			static function ( $id ) use ( $post ) {
				if ( 10 === (int) $id ) {
					return $post;
				}
				if ( 11 === (int) $id ) {
					return (object) array(
						'ID'          => 11,
						'post_type'   => 'attachment',
						'post_status' => 'inherit',
					);
				}
				return null;
			}
		);
		Functions\when( 'user_can' )->alias(
			static function ( $user_id, $cap, $object_id = null ) {
				return (int) $user_id === 1 && 'edit_post' === $cap && 10 === (int) $object_id;
			}
		);
		$this->assertTrue( Capabilities::can_use_post( 10, 1, $config ) );
		$this->assertSame( 'capability', Capabilities::can_use_post( 10, 2, $config ) );
		$this->assertSame( 'not_found', Capabilities::can_use_post( 99, 1, $config ) );
		$this->assertSame( 'post_type', Capabilities::can_use_post( 11, 1, $config ) );
	}

	public function test_approval_requires_clicking_users_capability() {
		$config = $this->config();
		Functions\when( 'user_can' )->alias(
			static function ( $user_id, $cap, $object_id = null ) {
				return (int) $user_id === 1;
			}
		);
		$this->assertTrue( Capabilities::can_approve( 'propose-new-draft', 0, array( 'post_type' => 'post' ), 1, $config ) );
		$this->assertSame( 'capability', Capabilities::can_approve( 'propose-new-draft', 0, array( 'post_type' => 'post' ), 2, $config ) );
		$this->assertSame( 'post_type', Capabilities::can_approve( 'propose-new-draft', 0, array( 'post_type' => 'user' ), 1, $config ) );
		$this->assertSame( 'capability', Capabilities::can_approve( 'propose-alt-text', 5, array(), 2, $config ) );
	}
}
