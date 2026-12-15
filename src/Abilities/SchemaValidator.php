<?php
/**
 * Small JSON Schema validator for ability arguments.
 *
 * @package Cokama\SiteAssistant\Core\Abilities
 */

namespace Cokama\SiteAssistant\Core\Abilities;

/**
 * Validates arguments against the allow-listed ability schemas without any
 * external dependency. Unknown keys are rejected because every ability schema
 * sets additionalProperties to false.
 */
final class SchemaValidator {

	/**
	 * Validate data against a schema.
	 *
	 * @param mixed               $data   Decoded input.
	 * @param array<string,mixed> $schema Schema.
	 * @param string              $path   Field path for messages.
	 * @return array<int,string> Error messages; empty means valid.
	 */
	public static function validate( $data, array $schema, $path = '' ) {
		$errors = array();
		$label  = '' === $path ? 'input' : $path;

		if ( isset( $schema['type'] ) ) {
			$types = is_array( $schema['type'] ) ? $schema['type'] : array( $schema['type'] );
			if ( ! self::matches_type( $data, $types ) ) {
				$errors[] = $label . ': must be ' . implode( ' or ', $types );
				return $errors;
			}
		}

		if ( isset( $schema['enum'] ) && is_array( $schema['enum'] ) && ! in_array( $data, $schema['enum'], true ) ) {
			$errors[] = $label . ': must be one of ' . implode( ', ', array_map( 'strval', $schema['enum'] ) );
		}

		$type = isset( $schema['type'] ) && is_string( $schema['type'] ) ? $schema['type'] : '';

		if ( 'object' === $type && ( is_array( $data ) || is_object( $data ) ) ) {
			$row = (array) $data;
			if ( isset( $schema['required'] ) && is_array( $schema['required'] ) ) {
				foreach ( $schema['required'] as $required ) {
					if ( ! array_key_exists( (string) $required, $row ) || null === $row[ (string) $required ] ) {
						$errors[] = ( '' === $path ? '' : $path . '.' ) . $required . ': is required';
					}
				}
			}
			$properties  = isset( $schema['properties'] ) ? (array) $schema['properties'] : array();
			$allow_extra = ! isset( $schema['additionalProperties'] ) || false !== $schema['additionalProperties'];
			foreach ( $row as $key => $value ) {
				$key   = (string) $key;
				$child = '' === $path ? $key : $path . '.' . $key;
				if ( isset( $properties[ $key ] ) ) {
					if ( is_array( $properties[ $key ] ) ) {
						$errors = array_merge( $errors, self::validate( $value, $properties[ $key ], $child ) );
					}
					continue;
				}
				if ( ! $allow_extra ) {
					$errors[] = $child . ': unexpected argument';
				}
			}
		}

		if ( 'array' === $type && is_array( $data ) ) {
			if ( isset( $schema['minItems'] ) && count( $data ) < (int) $schema['minItems'] ) {
				$errors[] = $label . ': needs at least ' . (int) $schema['minItems'] . ' items';
			}
			if ( isset( $schema['maxItems'] ) && count( $data ) > (int) $schema['maxItems'] ) {
				$errors[] = $label . ': allows at most ' . (int) $schema['maxItems'] . ' items';
			}
			if ( isset( $schema['items'] ) && is_array( $schema['items'] ) ) {
				foreach ( $data as $index => $item ) {
					$errors = array_merge( $errors, self::validate( $item, $schema['items'], $label . '[' . (int) $index . ']' ) );
				}
			}
		}

		if ( 'string' === $type && is_string( $data ) ) {
			$length = function_exists( 'mb_strlen' ) ? mb_strlen( $data, 'UTF-8' ) : strlen( $data );
			if ( isset( $schema['minLength'] ) && $length < (int) $schema['minLength'] ) {
				$errors[] = $label . ': is too short';
			}
			if ( isset( $schema['maxLength'] ) && $length > (int) $schema['maxLength'] ) {
				$errors[] = $label . ': is too long';
			}
		}

		if ( ( 'integer' === $type || 'number' === $type ) && ( is_int( $data ) || is_float( $data ) ) ) {
			if ( isset( $schema['minimum'] ) && $data < $schema['minimum'] ) {
				$errors[] = $label . ': is too small';
			}
			if ( isset( $schema['maximum'] ) && $data > $schema['maximum'] ) {
				$errors[] = $label . ': is too large';
			}
		}

		return $errors;
	}

	/**
	 * Whether a value matches one of the JSON schema types.
	 *
	 * @param mixed             $data  Value.
	 * @param array<int,string> $types Types.
	 * @return bool
	 */
	private static function matches_type( $data, array $types ) {
		foreach ( $types as $type ) {
			switch ( (string) $type ) {
				case 'object':
					if ( is_array( $data ) && ( empty( $data ) || array_keys( $data ) !== range( 0, count( $data ) - 1 ) ) ) {
						return true;
					}
					if ( is_object( $data ) ) {
						return true;
					}
					if ( is_array( $data ) && empty( $data ) ) {
						return true;
					}
					break;
				case 'array':
					if ( is_array( $data ) && ( empty( $data ) || array_keys( $data ) === range( 0, count( $data ) - 1 ) ) ) {
						return true;
					}
					break;
				case 'string':
					if ( is_string( $data ) ) {
						return true;
					}
					break;
				case 'integer':
					if ( is_int( $data ) ) {
						return true;
					}
					break;
				case 'number':
					if ( is_int( $data ) || is_float( $data ) ) {
						return true;
					}
					break;
				case 'boolean':
					if ( is_bool( $data ) ) {
						return true;
					}
					break;
				case 'null':
					if ( null === $data ) {
						return true;
					}
					break;
			}
		}
		return false;
	}
}
