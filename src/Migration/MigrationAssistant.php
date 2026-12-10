<?php

namespace Glovario\Migration;

use Glovario\Database\Transaction;
use Glovario\Domain\TypeRegistry;
use Glovario\Domain\VariableKey;
use Glovario\Repository\RuleRepository;
use Glovario\Repository\VariableRepository;
use Glovario\Usage\UsageScanner;

defined( 'ABSPATH' ) || exit;

final class MigrationAssistant {
	const OPTION = 'glovario_migration';
	const RESULT_OPTION = 'glovario_migration_last_result';
	const BATCH = 15;
	const MAX_SELECTION = 1000;
	const MAX_SNAPSHOT = 3 * MB_IN_BYTES;
	const VALUE_PREVIEW_LENGTH = 96;
	const EXPIRY_HOOK = 'glovario_expire_migration';

	private $variables;
	private $types;
	private $rules;
	private $usage;
	private $references;

	public function __construct( VariableRepository $variables, TypeRegistry $types, RuleRepository $rules, UsageScanner $usage ) {
		$this->variables = $variables;
		$this->types     = $types;
		$this->rules     = $rules;
		$this->usage     = $usage;
		$this->references = new LegacyReferences();
	}

	public function sources() {
		return array(
			'cgv'     => new CustomGlobalVariablesSource(),
			'snippet' => new SnippetShortcodesSource(),
			'sc'      => new ShortcoderSource(),
			'blocks'  => new BlocksSource(),
		);
	}

	public function catalog( Source $source, $check_collisions = true ) {
		$records = $source->records();
		if ( is_wp_error( $records ) ) {
			return $records;
		}
		$ids = array_count_values( array_column( $records, 'id' ) );
		foreach ( $records as &$record ) {
			$record['signature'] = $this->hash( $record );
			$reason = 'format';
			$record['data']      = 1 === $ids[ $record['id'] ] ? $this->normalize( $record, $reason ) : null;
			$record['review_reason'] = $record['data'] ? '' : $reason;
			$record['collision'] = false;
		}
		unset( $record );
		if ( $check_collisions ) {
			$keys = array_column( array_filter( array_column( $records, 'data' ) ), 'variable_key' );
			$known = $this->variables->migration_existing_keys( $keys );
			foreach ( $records as &$record ) {
				if ( $record['data'] ) {
					$key = $record['data']['variable_key'];
					$record['collision'] = VariableKey::taken( $key, $this->variables, isset( $known[ $key ] ) );
				}
			}
			unset( $record );
		}
		return $records;
	}

	public function state() {
		$state = get_option( self::OPTION, array() );
		return is_array( $state ) && 1 === ( $state['schema'] ?? 0 ) ? $state : array();
	}

	public function last_result() {
		$result = $this->archived_result();
		return 'complete' === ( $result['phase'] ?? '' ) ? $result : array();
	}

	public function archived_result( $id = '' ) {
		$result = get_option( self::RESULT_OPTION, array() );
		if ( ! is_array( $result ) || 1 !== ( $result['schema'] ?? 0 ) || ( '' !== $id && ( $result['id'] ?? '' ) !== $id ) ) {
			return array();
		}
		return 'undo' === ( $result['phase'] ?? '' ) || ( $result['expires'] ?? 0 ) > time() ? $result : array();
	}

	public function archived_undo_pending() {
		return 'undo' === ( $this->archived_result()['phase'] ?? '' );
	}

	public function advance_archived( $id, $expected, $operation ) {
		return $this->locked(
			function () use ( $id, $expected, $operation ) {
				$result = $this->archived_result( $id );
				if ( ! $result || $result['id'] !== $id || $this->step( $result ) !== $expected ) {
					return $this->changed();
				}
				if ( 'continue_previous' === $operation && 'undo' === $result['phase'] ) {
					return $this->perform_batch( $result, self::RESULT_OPTION );
				}
				if ( 'undo_previous' !== $operation || 'complete' !== $result['phase'] || ! $result['journal'] ) {
					return $this->changed();
				}
				$active = $this->state();
				if ( $active && ! in_array( $active['phase'], array( 'scan', 'preview' ), true ) ) {
					return $this->error( 'migration_in_progress', __( 'Finish or discard the current migration first.', 'glovario' ) );
				}
				$blocked = $this->undo_blocker( $result );
				if ( $blocked ) {
					return $blocked;
				}
				if ( ! $this->transactional_tables() ) {
					return $this->error( 'migration_storage', __( 'The database tables must support transactions before changes can be applied.', 'glovario' ) );
				}
				$saved = Transaction::run(
					function () use ( $result, $active ) {
						if ( $active && empty( $active['recheck'] ) ) {
							$active['recheck'] = true;
							$stale = $this->save( $active );
							if ( is_wp_error( $stale ) ) {
								return $stale;
							}
						}
						return $this->save( $this->start_undo( $result ), self::RESULT_OPTION );
					}
				);
				if ( ! is_wp_error( $saved ) ) {
					wp_clear_scheduled_hook( self::EXPIRY_HOOK, array( $id ) );
				}
				return $saved;
			}
		);
	}

	public function refresh_preview( $id, $step ) {
		$state = $this->state();
		if ( ( $state['id'] ?? '' ) !== $id || empty( $state['recheck'] ) ) {
			return $this->changed();
		}
		$refresh = array( $id, $step );
		return 'references' === $state['mode']
			? $this->prepare_references( $state['source'], $refresh )
			: $this->prepare( $state['source'], array_column( $state['items'], 'signature' ), false, $state['strategy'], $state['convert'], $refresh );
	}

	public function revise_selection( $id, $step, array $visible, array $selected, $all, $strategy ) {
		$state = $this->state();
		if ( ( $state['id'] ?? '' ) !== $id || 'selection' !== ( $state['phase'] ?? '' ) ) {
			return $this->changed();
		}
		// Only the rows shown on this page can be deselected; keep the other pages' choices.
		$selection = array_unique( array_merge( array_diff( array_column( $state['items'], 'signature' ), $visible ), array_intersect( $selected, $visible ) ) );
		return $this->prepare( $state['source'], $selection, $all, $strategy, $state['convert'], array( $id, $step ) );
	}

	private function preparing_blocker( $refresh ) {
		if ( $this->archived_undo_pending() ) {
			return $this->error( 'migration_previous_in_progress', __( 'Finish undoing the previous migration before continuing here.', 'glovario' ) );
		}
		$state = $this->state();
		if ( $refresh ) {
			$editable = ! empty( $state['recheck'] ) || 'selection' === ( $state['phase'] ?? '' );
			return $editable && array( $state['id'], $this->step( $state ) ) === $refresh ? null : $this->changed();
		}
		return $state ? $this->error( 'migration_in_progress', __( 'Finish or discard the current migration first.', 'glovario' ) ) : null;
	}

	private function carry_preview_baseline( $state, $refresh ) {
		if ( $refresh && ! empty( $this->state()['recheck'] ) ) {
			$old = $this->state();
			$state['recheck_baseline'] = array(
				'variables' => count( $old['items'] ) - count( array_keys( array_column( $old['items'], 'operation' ), 'skip', true ) ),
				'references' => 'preview' === $old['phase'] ? $old['eligible'] : null,
			);
		}
		return $state;
	}

	public function origin_counts() {
		return $this->variables->migration_source_counts();
	}

	public function linked_identifiers( $source ) {
		$linked = array();
		foreach ( $this->variables->migration_origins( $source, Source::MAX_RECORDS + 1 ) as $row ) {
			$origin = json_decode( $row['migration_origin'], true, 6 );
			foreach ( (array) ( $origin['identifiers'] ?? array() ) as $identifier ) {
				if ( is_string( $identifier ) ) {
					$linked[ $identifier ] = $row['variable_key'];
				}
			}
		}
		return $linked;
	}

	public function undo_blocker( $state ) {
		if ( ! in_array( 'post', array_column( $state['journal'] ?? array(), 'kind' ), true ) ) {
			return null;
		}
		$source = $this->sources()[ $state['source'] ] ?? null;
		if ( ! $source ) {
			return $this->changed();
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		if ( is_plugin_active( $source::FILE ) && array_filter( $source::TAGS, 'shortcode_exists' ) ) {
			return null;
		}
		return $this->error(
			'migration_source_inactive',
			/* translators: %s: original plugin name. */
			sprintf( __( 'Undo is paused. Activate %s before restoring its references. No new changes were made.', 'glovario' ), $source::NAME )
		);
	}

	public function reopen_result() {
		return $this->locked(
			function () {
				$last = $this->last_result();
				if ( ! $last || $this->state() ) {
					  return $this->changed();
				}
				$result = $this->save( $last );
				if ( ! is_wp_error( $result ) ) {
					delete_option( self::RESULT_OPTION );
				}
				return $result;
			}
		);
	}

	private function base_state( $source_id, $mode ) {
		return array(
			'schema' => 1,
			'id' => wp_generate_uuid4(),
			'source' => $source_id,
			'mode' => $mode,
			'strategy' => 'skip',
			'convert' => true,
			'phase' => 'scan',
			'cursor' => 0,
			'scanned' => 0,
			'discovered' => 0,
			'unsupported' => 0,
			'conflicts' => 0,
			'skipped' => 0,
			'eligible' => 0,
			'unresolved' => 0,
			'remaining' => array(),
			'converted' => 0,
			'items' => array(),
			'posts' => array(),
			'mapping' => array(),
			'journal' => array(),
			'conflict_notes' => array(),
			'bytes' => 0,
			'position' => 0,
			'expires' => 0,
		);
	}

	public function prepare_references( $source_id, $refresh = null ) {
		return $this->locked(
			function () use ( $source_id, $refresh ) {
				$blocked = $this->preparing_blocker( $refresh );
				if ( $blocked ) {
					return $blocked;
				}
				$targets = $this->historical_targets( $source_id );
				if ( is_wp_error( $targets ) ) {
					return $targets;
				}
				$state = $this->base_state( $source_id, 'references' );
				$state['targets'] = $targets;
				$state['mapping'] = array_column( $targets, 'variable_key', 'identifier' );
				$state['discovered'] = count( array_unique( array_column( $targets, 'id' ) ) );
				return $this->save( $this->carry_preview_baseline( $state, $refresh ) );
			}
		);
	}

	public function manual_key( $record ) {
		if ( ! $this->manual_supported( $record ) ) {
			return '';
		}
		$key = strtolower( $record['id'] );
		if ( ! preg_match( '/^[a-z0-9_-]{1,60}$/D', $key ) || 0 === strpos( $key, 'glovario_builtin_' ) ) {
			return '';
		}
		if ( ! VariableKey::taken( $key, $this->variables ) ) {
			return $key;
		}
		// Never attach provenance to an unrelated variable of the same name.
		$alternate = substr( $key, 0, 49 ) . '_manual';
		return VariableKey::taken( $alternate, $this->variables ) ? '' : $alternate;
	}

	public function with_manual_origin( $state_id, $step, $identifier, $signature, $key, $create ) {
		return $this->locked(
			function () use ( $state_id, $step, $identifier, $signature, $key, $create ) {
				$state = $this->state();
				if ( ( $state['id'] ?? '' ) !== $state_id || $this->step( $state ) !== $step || ! empty( $state['recheck'] ) || $this->archived_undo_pending() || ! in_array( $state['phase'], array( 'preview', 'complete' ), true ) ) {
					return $this->changed();
				}
				$allowed = false;
				foreach ( $state['remaining'] ?? array() as $row ) {
					if ( $row['key'] === $identifier && 'not_linked' === $row['reason'] && current_user_can( 'edit_post', $row['post'] ) ) {
						$allowed = true;
						break;
					}
				}
				$source = $this->sources()[ $state['source'] ] ?? null;
				if ( ! $allowed || ! $source ) {
					return $this->changed();
				}
				$catalog = $this->catalog( $source, false );
				if ( is_wp_error( $catalog ) ) {
					return $catalog;
				}
				$matches = array_values(
					array_filter(
						$catalog,
						static function ( $record ) use ( $identifier ) {
							return $record['id'] === $identifier || in_array( $identifier, $record['aliases'], true );
						}
					)
				);
				if ( 1 !== count( $matches ) || $matches[0]['signature'] !== $signature || '' === $key || $this->manual_key( $matches[0] ) !== $key ) {
					return $this->changed();
				}
				$record = $matches[0];
				$links = $this->variables->migration_origins( $state['source'], Source::MAX_RECORDS + 1 );
				if ( count( $links ) >= Source::MAX_RECORDS ) {
					return $source->dataset_error();
				}
				foreach ( $links as $link ) {
					$origin = json_decode( $link['migration_origin'], true, 6 );
					if ( ( $origin['original_id'] ?? null ) === $record['original_id'] ||
						array_intersect( (array) ( $origin['identifiers'] ?? array() ), array_merge( array( $record['id'] ), $record['aliases'] ) ) ) {
						return $this->changed();
					}
				}
				if ( ! $this->transactional_tables() ) {
					return $this->error( 'migration_storage', __( 'The database tables must support transactions before changes can be applied.', 'glovario' ) );
				}
				return Transaction::run(
					function () use ( $create, $state, $record ) {
						return $create(
							array(
								'migration_source' => $state['source'],
								'migration_origin' => $this->origin( $record, true ),
							)
						);
					}
				);
			}
		);
	}

	private function manual_supported( $record ) {
		return empty( $record['data'] ) && in_array( $record['review_reason'] ?? '', array( 'dynamic', 'markup' ), true );
	}

	private function historical_targets( $source_id ) {
		$source = $this->sources()[ $source_id ] ?? null;
		if ( ! $source ) {
			return $this->changed();
		}
		$rows = $this->variables->migration_origins( $source_id, Source::MAX_RECORDS + 1 );
		if ( count( $rows ) > Source::MAX_RECORDS ) {
			return $source->dataset_error();
		}
		$catalog = $this->catalog( $source, false );
		if ( is_wp_error( $catalog ) ) {
			return $catalog;
		}
		$live = array();
		$manual_live = array();
		foreach ( $catalog as $record ) {
			foreach ( array_merge( array( $record['id'] ), $record['aliases'] ) as $identifier ) {
				$live[ $identifier ][] = $record['data'] ? $record['original_id'] : null;
				$manual_live[ $identifier ][] = ( $record['data'] || $this->manual_supported( $record ) ) ? $record['original_id'] : null;
			}
		}
		$candidates = array();
		foreach ( $rows as $row ) {
			$origin = json_decode( $row['migration_origin'], true, 6 );
			if ( 1 !== ( $origin['version'] ?? 0 ) || ! is_string( $origin['original_id'] ?? null ) || ! is_array( $origin['identifiers'] ?? null ) ) {
				continue;
			}
			foreach ( $origin['identifiers'] as $identifier ) {
				if ( ! is_string( $identifier ) || ! preg_match( '/^(?:[a-zA-Z0-9_-]{1,60}|#[0-9]{1,20})$/D', $identifier ) ) {
					continue;
				}
				$compatible = true === ( $origin['manual'] ?? false ) ? $manual_live : $live;
				if ( isset( $compatible[ $identifier ] ) && array( $origin['original_id'] ) !== $compatible[ $identifier ] ) {
					continue;
				}
				$candidates[ $identifier ][] = array(
					'identifier' => $identifier,
					'variable_key' => $row['variable_key'],
					'id' => $row['id'],
					'fingerprint' => $this->hash( $row['migration_origin'] ),
					'tokens' => true === ( $origin['attributes']['tokens'] ?? false ),
				);
			}
		}
		$targets = array();
		foreach ( $candidates as $matches ) {
			if ( 1 === count( $matches ) ) {
				$targets[] = $matches[0];
			}
		}
		return $targets;
	}

	public function prepare( $source_id, $selection, $all, $strategy, $convert, $refresh = null ) {
		return $this->locked(
			function () use ( $source_id, $selection, $all, $strategy, $convert, $refresh ) {
				$blocked = $this->preparing_blocker( $refresh );
				if ( $blocked ) {
					return $blocked;
				}
				$source = $this->sources()[ $source_id ] ?? null;
				if ( ! $source || ! in_array( $strategy, array( 'skip', 'rename', 'overwrite' ), true ) ) {
					return $this->changed();
				}
				$catalog = $this->catalog( $source );
				if ( is_wp_error( $catalog ) ) {
					return $catalog;
				}
				$selected = array_values(
					array_filter(
						$catalog,
						static function ( $row ) use ( $all, $selection ) {
							return $row['data'] && ( $all || in_array( $row['signature'], $selection, true ) );
						}
					)
				);
				if ( ! $selected || count( $selected ) > self::MAX_SELECTION || ( ! $all && count( $selected ) !== count( $selection ) ) ) {
					/* translators: %d: maximum selection size. */
					return $this->error( 'migration_selection', sprintf( __( 'Select up to %d compatible variables per migration. Refresh the list if the source has changed.', 'glovario' ), self::MAX_SELECTION ) );
				}
				$state = $this->base_state( $source_id, 'import' );
				$state['strategy'] = $strategy;
				$state['convert'] = (bool) $convert;
				$state['discovered'] = count( $catalog );
				$state['unsupported'] = count(
					array_filter(
						$catalog,
						static function ( $row ) {
								return ! $row['data']; }
					)
				);
				$keys = array_count_values(
					array_map(
						static function ( $row ) {
							return $row['data']['variable_key'];
						},
						$selected
					)
				);
				$rename_keys = array();
				foreach ( $selected as $record ) {
					$rename_keys[ $record['id'] ] = substr( $record['data']['variable_key'], 0, 40 ) . '_' . substr( $this->hash( array( $source_id, $record['id'] ) ), 0, 12 );
				}
				$known = $this->variables->migration_existing_keys( array_values( $rename_keys ) );
				foreach ( $selected as $record ) {
					$renamed = $rename_keys[ $record['id'] ];
					$item = $this->plan_item( $record, $source_id, $strategy, $keys, $renamed, isset( $known[ $renamed ] ) );
					$state['conflicts'] += (int) $item['conflict'];
					$state['skipped'] += (int) ( 'skip' === $item['operation'] );
					$state['items'][] = $item;
					if ( 'skip' !== $item['operation'] ) {
						foreach ( array_merge( array( $record['id'] ), $record['aliases'] ) as $id ) {
							$state['mapping'][ $id ] = isset( $state['mapping'][ $id ] ) ? false : $item['data']['variable_key'];
						}
					}
				}
				$state['mapping'] = array_filter( $state['mapping'], 'is_string' );
				if ( ! $this->plan_fits( $state ) ) {
					return $this->oversized_plan();
				}
				return $this->save( $this->carry_preview_baseline( $state, $refresh ) );
			}
		);
	}

	public function advance( $id, $expected, $operation ) {
		return $this->locked(
			function () use ( $id, $expected, $operation ) {
				$state = $this->state();
				if ( 'discard' !== $operation && ( ! empty( $state['recheck'] ) || $this->archived_undo_pending() ) ) {
					return $this->error( 'migration_preview_stale', __( 'Refresh the preview after undoing the previous migration.', 'glovario' ) );
				}
				if ( ( $state['id'] ?? '' ) !== $id || $this->step( $state ) !== $expected ) {
					  return $this->changed();
				}
				$phase = $state['phase'];
				if ( $state['expires'] && time() >= $state['expires'] && ! in_array( $operation, array( 'discard', 'leave' ), true ) ) {
					return $this->error( 'migration_expired', __( 'This operation can no longer be undone. Go back to the source plugins to start again.', 'glovario' ) );
				}
				if ( 'leave' === $operation && in_array( $phase, array( 'complete', 'undone' ), true ) ) {
					if ( $state['journal'] && $state['expires'] > time() && ! update_option( self::RESULT_OPTION, $state, false ) && $this->last_result() !== $state ) {
						return $this->changed();
					}
					delete_option( self::OPTION );
					return true;
				}
				if ( 'discard' === $operation && ( ! $state['journal'] || in_array( $phase, array( 'complete', 'undone' ), true ) ) ) {
					delete_option( self::OPTION );
					wp_clear_scheduled_hook( self::EXPIRY_HOOK, array( $id ) );
					return true;
				}
				if ( 'scan' === $operation && 'scan' === $phase ) {
					return $this->scan_batch( $state );
				}
				if ( 'edit_selection' === $operation && 'preview' === $phase && 'import' === $state['mode'] && ! $state['journal'] ) {
					$state['phase'] = 'selection';
					return $this->save( $state );
				}
				if ( 'apply_values' === $operation && 'preview' === $phase && 'references' !== ( $state['mode'] ?? 'import' ) ) {
					$state['convert'] = false;
					return $this->begin_apply( $state );
				}
				if ( 'apply' === $operation && 'preview' === $phase ) {
					return $this->begin_apply( $state );
				}
				if ( 'continue' === $operation && in_array( $phase, array( 'variables', 'references', 'undo' ), true ) ) {
					return $this->perform_batch( $state );
				}
				if ( 'undo' === $operation && $state['journal'] && in_array( $phase, array( 'variables', 'references', 'complete' ), true ) ) {
					$blocked = $this->undo_blocker( $state );
					if ( $blocked ) {
						return $blocked;
					}
					wp_clear_scheduled_hook( self::EXPIRY_HOOK, array( $id ) );
					return $this->save( $this->start_undo( $state ) );
				}
				return $this->changed();
			}
		);
	}

	private function start_undo( $state ) {
		$state['phase'] = 'undo';
		$state['expires'] = 0;
		$state['undo_counts'] = array();
		$state['undo_rows'] = array();
		$state['conflict_notes'] = array();
		return $state;
	}

	public function step( $state ) {
		return $this->hash( array( $state['phase'] ?? '', $state['cursor'] ?? 0, $state['position'] ?? 0, count( $state['journal'] ?? array() ) ) );
	}

	public function expire( $id ) {
		$this->locked(
			function () use ( $id ) {
				$state = $this->state();
				if ( ( $state['id'] ?? '' ) === $id && ! empty( $state['expires'] ) && time() >= $state['expires'] ) {
					  delete_option( self::OPTION );
				}
				$last = get_option( self::RESULT_OPTION, array() );
				if ( ( $last['id'] ?? '' ) === $id && ! empty( $last['expires'] ) && time() >= $last['expires'] ) {
					delete_option( self::RESULT_OPTION );
				}
			}
		);
	}

	private function normalize( $record, &$reason ) {
		$value = $record['value'];
		$key = strtolower( $record['id'] );
		if ( $record['review'] ) {
			$reason = is_string( $record['review'] ) ? $record['review'] : 'source_behavior';
			return null;
		}
		if ( ! is_scalar( $value ) || is_bool( $value ) || ! preg_match( '/^[a-z0-9_-]{1,60}$/D', $key ) || 0 === strpos( $key, 'glovario_builtin_' ) ) {
			return null;
		}
		$value = (string) $value;
		// Treat any bracketed token as ambiguous: third-party shortcode names may include punctuation or Unicode.
		if ( strlen( $value ) > Source::MAX_VALUE_BYTES || wp_check_invalid_utf8( $value ) !== $value || false !== strpos( $value, "\0" ) ) {
			return null;
		}
		if ( preg_match( '~\[[^\[\]]*\]|\{\{|%%|\$\$~i', $value ) ) {
			$reason = 'dynamic';
			return null;
		}
		if ( preg_match( '~<\s*[!?]~', $value ) ) {
			$reason = 'markup';
			return null;
		}
		$type = false !== strpos( $value, "\n" ) ? 'multiline' : 'text';
		if ( preg_match( '~</?[a-z][^>]*>~i', $value ) ) {
			$type = 'html';
		}
		$clean = $this->types->sanitize( $value, $type );
		$compare = static function ( $text ) use ( $type ) {
			if ( 'html' === $type ) {
				$text = TypeRegistry::html_comparison( $text );
			}
			return str_replace( "\r\n", "\n", html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		};
		if ( true !== $this->types->validate( $clean, $type ) || $compare( $value ) !== $compare( $clean ) ) {
			$reason = 'html' === $type ? 'markup' : 'format';
			return null;
		}
		$label = wp_html_excerpt( sanitize_text_field( $record['label'] ), 190, '' );
		return array(
			'variable_key' => $key,
			'label'        => '' === $label ? $key : $label,
			'type'         => $type,
			'value'        => $clean,
			'description'  => sanitize_textarea_field( $record['description'] ),
		);
	}

	private function plan_item( $record, $source, $strategy, $keys, $renamed, $rename_taken ) {
		$data = $record['data'];
		$key  = $data['variable_key'];
		$conflict = $record['collision'] || $keys[ $key ] > 1;
		$existing = $conflict && 'overwrite' === $strategy ? $this->variables->find_by_key( $key ) : null;
		$operation = 'create';
		if ( VariableKey::taken( $renamed, $this->variables, $rename_taken ) ) {
			// A repeated rename must never create a new suffixed copy.
			$operation = 'skip';
			$conflict  = true;
		} elseif ( $conflict ) {
			$operation = 'skip';
			if ( 'rename' === $strategy && ! isset( $keys[ $renamed ] ) ) {
				$data['variable_key'] = $renamed;
				$operation = 'rename';
			} elseif ( 'overwrite' === $strategy && $existing && 1 === $keys[ $key ] && strlen( $existing['value'] . $existing['description'] ) <= Source::MAX_VALUE_BYTES && ! $this->rules->for_variable( $existing['id'] ) && $existing['type'] === $data['type'] ) {
				$operation = 'overwrite';
			}
		}
		$data['migration_source'] = $source;
		$data['migration_origin'] = $this->origin( $record );
		return array(
			'signature' => $record['signature'],
			'original' => $record['id'],
			'data' => $data,
			'operation' => $operation,
			'conflict' => $conflict,
			'expected' => 'overwrite' === $operation ? $this->hash( $existing ) : '',
			'recovery_bytes' => 'overwrite' === $operation ? $this->snapshot_bytes( $existing ) : 0,
		);
	}

	private function origin( $record, $manual = false ) {
		$data = array(
			'version' => 1,
			'original_id' => $record['original_id'],
			'identifiers' => array_values( array_unique( array_merge( array( $record['id'] ), $record['aliases'] ) ) ),
			'attributes' => $record['attributes'],
		);
		if ( $manual ) {
			$data['manual'] = true;
		}
		return wp_json_encode( $data );
	}

	private function post_types() {
		$types = array_values( get_post_types( array( 'public' => true ) ) );
		$types[] = 'wp_block';
		return array_values( array_diff( $types, array( 'attachment', 'shortcoder', 'wpcmsb_cms_block', 'glcm', 'c9_vars_variable', 'elementor_library', 'fl-builder-template' ) ) );
	}

	private function scan_batch( $state ) {
		global $wpdb;
		$source = $this->reference_source( $state );
		$types = $this->post_types();
		$format = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		// Native content only, in primary-key order. Large posts are returned as IDs only.
		$sql = "SELECT ID, post_title, CASE WHEN OCTET_LENGTH(post_content) <= %d THEN post_content END AS post_content FROM %i WHERE ID > %d AND post_type IN ($format) AND post_status IN ('publish','future','draft','pending','private') ORDER BY ID LIMIT %d";
		$args = array_merge( array( LegacyReferences::MAX_CONTENT_BYTES, $wpdb->posts, $state['cursor'] ), $types, array( self::BATCH ) );
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- SQL varies only in the number of placeholders; bounded scan of current site post bodies.
		if ( $wpdb->last_error ) {
			return $this->changed();
		}
		foreach ( $rows as $row ) {
			$id = (int) $row['ID'];
			$state['cursor'] = $id;
			$state['scanned'] = ( $state['scanned'] ?? 0 ) + 1;
			if ( null === $row['post_content'] ) {
				$state['uninspected'] = ( $state['uninspected'] ?? 0 ) + 1;
				continue;
			}
			$editable = $this->can_rewrite( $id );
			$mapping = $editable ? $state['mapping'] : array();
			$report = count( $state['remaining'] ?? array() ) < LegacyReferences::REPORT_LIMIT && ( $editable || current_user_can( 'edit_post', $id ) );
			$review = $this->references->rewrite( $row['post_content'], $source, $mapping, $report );
			$state['unresolved'] += $review['unresolved'];
			$this->add_remaining( $state, $review['remaining'], $id, $editable ? '' : 'manual' );
			if ( ! $review['converted'] ) {
				continue;
			}
			$bytes = 2 * strlen( $row['post_content'] );
			if ( $state['bytes'] + $bytes > MB_IN_BYTES || count( $state['posts'] ) >= 250 ) {
				$state['unresolved'] += $review['converted'];
				$this->add_remaining( $state, $review['matches'], $id, 'retry' );
				continue;
			}
			$state['bytes'] += $bytes;
			$state['eligible'] += $review['converted'];
			$state['posts'][] = array(
				'id' => $id,
				'title' => wp_html_excerpt( $row['post_title'], 190, '' ),
				'before' => $this->hash( $row['post_content'] ),
				'after' => $this->hash( $review['content'] ),
				'count' => $review['converted'],
				'example' => $review['example'],
			);
		}
		if ( count( $rows ) < self::BATCH ) {
			$state['phase'] = 'preview';
		}
		return $this->save( $state );
	}

	private function add_remaining( &$state, $rows, $post_id, $reason = '' ) {
		foreach ( $rows as $row ) {
			if ( count( $state['remaining'] ?? array() ) >= LegacyReferences::REPORT_LIMIT ) {
				break;
			}
			$row['post'] = (int) $post_id;
			$row['reason'] = '' !== $reason ? $reason : $row['reason'];
			$state['remaining'][] = $row;
		}
	}

	private function reference_source( $state ) {
		$source = $this->sources()[ $state['source'] ];
		if ( $source instanceof BlocksSource && 'references' === ( $state['mode'] ?? '' ) ) {
			$source->use_saved_tokens(
				array_column(
					array_filter(
						$state['targets'],
						static function ( $target ) {
							return $target['tokens'];
						}
					),
					'identifier'
				)
			);
		}
		return $source;
	}

	private function can_rewrite( $id ) {
		if ( ! function_exists( 'wp_check_post_lock' ) ) {
			require_once ABSPATH . 'wp-admin/includes/post.php';
		}
		if ( ! current_user_can( 'edit_post', $id ) || wp_check_post_lock( $id ) ) {
			return false;
		}
		foreach ( array( '_elementor_data', '_fl_builder_data', '_fl_builder_draft', '_bricks_page_content_2', '_et_pb_use_builder', '_wpb_vc_js_status', '_breakdance_data' ) as $meta ) {
			if ( metadata_exists( 'post', $id, $meta ) ) {
				return false;
			}
		}
		return true;
	}

	private function begin_apply( $state ) {
		if ( ! $this->plan_fits( $state ) ) {
			return $this->oversized_plan();
		}
		if ( 'references' === ( $state['mode'] ?? '' ) ) {
			if ( ! $state['posts'] || $this->historical_targets( $state['source'] ) !== $state['targets'] ) {
				return $this->changed();
			}
			$state['phase'] = 'references';
			return $this->save( $state );
		}
		$catalog = $this->catalog( $this->sources()[ $state['source'] ], false );
		if ( is_wp_error( $catalog ) ) {
			return $catalog;
		}
		$signatures = array_column( $catalog, 'signature' );
		if ( array_diff( array_column( $state['items'], 'signature' ), $signatures ) ) {
			return $this->changed();
		}
		$state['phase'] = 'variables';
		return $this->save( $state );
	}

	private function perform_batch( $state, $option = self::OPTION ) {
		if ( 'undo' === $state['phase'] ) {
			$blocked = $this->undo_blocker( $state );
			if ( $blocked ) {
				return $blocked;
			}
		}
		if ( ! $this->transactional_tables() ) {
			return $this->error( 'migration_storage', __( 'The database tables must support transactions before changes can be applied.', 'glovario' ) );
		}
		$phase = $state['phase'];
		$result = Transaction::run(
			function () use ( &$state, $phase, $option ) {
				$original_count = count( $state['journal'] );
				$used_keys = null;
				for ( $i = 0; $i < self::BATCH; ++$i ) {
					if ( 'undo' === $phase ) {
						$entry = array_pop( $state['journal'] );
						if ( ! $entry ) {
							  $state['phase'] = 'undone';
							  break;
						}
						$result = $this->undo_entry( $entry, $used_keys );
					} else {
						$items = 'variables' === $phase ? $state['items'] : $state['posts'];
						if ( ! isset( $items[ $state['position'] ] ) ) {
							$state['phase'] = 'variables' === $phase && $state['convert'] && $state['posts'] ? 'references' : 'complete';
							$state['position'] = 0;
							break;
						}
						$item = $items[ $state['position']++ ];
						$result = 'variables' === $phase ? $this->apply_variable( $item, $state ) : $this->apply_post( $item, $state );
						if ( 'variables' === $phase ) {
							// Only the approved plan for the pending items needs a copy of the value.
							unset( $state['items'][ $state['position'] - 1 ]['data']['value'], $state['items'][ $state['position'] - 1 ]['data']['description'] );
						}
					}
					if ( is_wp_error( $result ) ) {
						return $result;
					}
					if ( 'undo' === $phase ) {
						$this->report_undo( $state, $entry, $result );
						$result = true === $result;
					}
					if ( false === $result ) {
						$state['conflict_notes'][] = 'undo' === $phase ? $entry['label'] : ( $item['original'] ?? $item['title'] );
						if ( 'variables' === $phase ) {
							$state['skipped']++;
						} elseif ( 'references' === $phase ) {
							$state['unresolved'] += $item['count'];
							if ( current_user_can( 'edit_post', $item['id'] ) ) {
								$example = $this->references->rewrite( $item['example'][0] ?? '', $this->reference_source( $state ), array(), true );
								$this->add_remaining( $state, $example['remaining'], $item['id'], 'retry' );
							}
						}
					}
				}
				if ( in_array( $state['phase'], array( 'complete', 'undone' ), true ) ) {
					$state['expires'] = time() + 7 * DAY_IN_SECONDS;
				}
				if ( 'undo' !== $phase && count( $state['journal'] ) > $original_count && $this->last_result() ) {
					// Keep the previous undo until a real change succeeds. This
					// deletion and the first applied changes commit together.
					if ( ! delete_option( self::RESULT_OPTION ) ) {
						return $this->changed();
					}
				}
				return $this->save( $state, $option );
			}
		);
		if ( ! is_wp_error( $result ) && $state['expires'] ) {
			wp_schedule_single_event( $state['expires'], self::EXPIRY_HOOK, array( $state['id'] ) );
		}
		return $result;
	}

	private function report_undo( &$state, $entry, $result ) {
		$kind = 'post' === $entry['kind'] ? 'post' : ( $entry['before'] ? 'value' : 'removed' );
		$status = true === $result ? $kind : 'unchanged';
		$state['undo_counts'][ $status ] = ( $state['undo_counts'][ $status ] ?? 0 ) + 1;
		if ( count( $state['undo_rows'] ?? array() ) < LegacyReferences::REPORT_LIMIT ) {
			$state['undo_rows'][] = array(
				'id' => (int) $entry['id'],
				'label' => wp_html_excerpt( $entry['label'], 140, '…' ),
				'kind' => $kind,
				'status' => $status,
				'reason' => is_string( $result ) ? $result : '',
			);
		}
	}

	private function apply_variable( $item, &$state ) {
		if ( 'skip' === $item['operation'] ) {
			return true;
		}
		$key = $item['data']['variable_key'];
		$before = $this->lock_variable( $key );
		if ( 'overwrite' === $item['operation'] ) {
			if ( ! $before || $this->hash( $before ) !== $item['expected'] || $this->rules->for_variable( $before['id'] ) ) {
				$this->exclude_key( $state, $key );
				return false;
			}
			$after = $this->variables->update( $before['id'], $item['data'] );
		} else {
			if ( $before || VariableKey::taken( $key, $this->variables ) ) {
				$this->exclude_key( $state, $key );
				return false;
			}
			$after = $this->variables->insert( $item['data'] + array( 'category_id' => null ) );
		}
		if ( is_wp_error( $after ) ) {
			return $after;
		}
		$state['journal'][] = array(
			'kind' => 'variable',
			'operation' => $item['operation'],
			'label' => $key,
			'id' => $after['id'],
			'before' => $before,
			'after' => $this->hash( $after ),
			'value_preview' => $this->value_excerpt( $after['value'] ),
		);
		return true;
	}

	private function exclude_key( &$state, $key ) {
		$state['mapping'] = array_diff( $state['mapping'], array( $key ) );
	}

	private function apply_post( $item, &$state ) {
		$id = $item['id'];
		$post = $this->lock_post( $id );
		if ( ! $post || ! in_array( $post['post_type'], $this->post_types(), true ) || ! in_array( $post['post_status'], array( 'publish', 'future', 'draft', 'pending', 'private' ), true ) || ! $this->can_rewrite( $id ) || $this->hash( $post['post_content'] ) !== $item['before'] ) {
			return false;
		}
		$review = $this->references->rewrite( $post['post_content'], $this->reference_source( $state ), $state['mapping'] );
		if ( $this->hash( $review['content'] ) !== $item['after'] ) {
			return false;
		}
		// Avoid converting a reference into a missing or edited variable if another
		// administrator changed the destination between the two application phases.
		$targets = array_fill_keys( $review['targets'], null );
		$saved = array_column( $state['targets'] ?? array(), null, 'variable_key' );
		foreach ( $state['journal'] as $entry ) {
			if ( 'variable' === $entry['kind'] && array_key_exists( $entry['label'], $targets ) ) {
				$targets[ $entry['label'] ] = $entry['after'];
			}
		}
		foreach ( $targets as $key => $fingerprint ) {
			$current = $this->lock_variable( (string) $key );
			if ( ! $current ) {
				return false;
			}
			if ( 'references' === ( $state['mode'] ?? '' ) ) {
				$expected = $saved[ $key ] ?? array();
				if ( ( $expected['id'] ?? '' ) !== $current['id'] || $state['source'] !== $current['migration_source'] || ( $expected['fingerprint'] ?? '' ) !== $this->hash( $current['migration_origin'] ) ) {
					return false;
				}
			} elseif ( $this->hash( $current ) !== $fingerprint || $this->rules->for_variable( $current['id'] ) ) {
				return false;
			}
		}
		$written = $this->write_post( $id, $review['content'] );
		if ( is_wp_error( $written ) ) {
			return $written;
		}
		$state['converted'] += $review['converted'];
		$state['journal'][] = array(
			'kind' => 'post',
			'label' => $item['title'],
			'id' => $id,
			'before' => $post['post_content'],
			'after' => $item['after'],
		);
		return true;
	}

	private function undo_entry( $entry, &$used_keys ) {
		if ( 'post' === $entry['kind'] ) {
			$post = $this->lock_post( $entry['id'] );
			if ( ! $post ) {
				return 'missing';
			}
			if ( $this->hash( $post['post_content'] ) !== $entry['after'] ) {
				return 'post_changed';
			}
			if ( ! $this->can_rewrite( $entry['id'] ) ) {
				return 'post_unavailable';
			}
			$used_keys = null;
			return $this->write_post( $entry['id'], $entry['before'] );
		}
		$current = $this->lock_variable( $entry['label'] );
		if ( ! $current || (int) $current['id'] !== (int) $entry['id'] ) {
			return 'variable_missing';
		}
		if ( ! $this->matches_variable( $current, $entry['after'] ) || $this->rules->for_variable( $entry['id'] ) ) {
			return 'variable_changed';
		}
		if ( $entry['before'] ) {
			// Restoring the old value can add nested references in this same batch.
			$used_keys = null;
			$saved = $this->variables->update( $entry['id'], $entry['before'] );
			return is_wp_error( $saved ) ? $saved : true;
		}
		// Check the site once per batch of removals, not once per variable. An
		// unchanged variable created by this import is static and has no rules.
		$used_keys = $used_keys ?? $this->usage->used_keys();
		if ( isset( $used_keys[ $entry['label'] ] ) ) {
			return 'in_use';
		}
		return $this->variables->delete( $entry['id'] ) ? true : $this->changed();
	}

	private function matches_variable( $row, $fingerprint ) {
		if ( $this->hash( $row ) === $fingerprint ) {
			return true;
		}
		if ( null === $row['migration_source'] && null === $row['migration_origin'] ) {
			// Undo records made before the origin columns were added hash the older row shape.
			unset( $row['migration_source'], $row['migration_origin'] );
			return $this->hash( $row ) === $fingerprint;
		}
		return false;
	}

	private function write_post( $id, $content ) {
		$saved = wp_update_post(
			array(
				'ID' => $id,
				'post_content' => wp_slash( $content ),
			),
			true
		);
		$post  = $this->lock_post( $id );
		if ( ! $saved || is_wp_error( $saved ) || ! $post || $content !== $post['post_content'] ) {
			return $this->error( 'migration_write', __( 'A save failed or altered the reviewed content. This batch was rolled back.', 'glovario' ) );
		}
		return true;
	}

	private function lock_post( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT post_content, post_type, post_status FROM %i WHERE ID = %d FOR UPDATE', $wpdb->posts, $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh snapshot and row lock before WordPress saves.
	}

	private function lock_variable( $key ) {
		global $wpdb;
		$this->variables->invalidate( $key );
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE variable_key = %s FOR UPDATE', $wpdb->prefix . 'glovario_variables', $key ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh snapshot and row lock before updating variables.
	}

	private function transactional_tables() {
		global $wpdb;
		foreach ( array( $wpdb->options, $wpdb->posts, $wpdb->postmeta, $wpdb->prefix . 'glovario_variables', $wpdb->prefix . 'glovario_rules' ) as $table ) {
			$status = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $table ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify that data and recovery journal can commit atomically.
			if ( 'InnoDB' !== ( $status['Engine'] ?? '' ) ) {
				return false;
			}
		}
		return true;
	}

	private function locked( $callback ) {
		global $wpdb;
		$key = 'glovario.' . md5( DB_NAME . ':' . $wpdb->prefix );
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $key ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Per-site mutex across requests.
			return $this->error( 'migration_busy', __( 'Another migration request is running. Please try again.', 'glovario' ) );
		}
		try {
			wp_cache_delete( self::OPTION, 'options' );
			wp_cache_delete( self::RESULT_OPTION, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			return $callback();
		} catch ( \Throwable $exception ) {
			return $this->error( 'migration_failed', __( 'The migration batch failed. Review its progress before retrying.', 'glovario' ) );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Release the site mutex.
		}
	}

	private function save( $state, $option = self::OPTION ) {
		if ( $this->snapshot_bytes( $state ) > self::MAX_SNAPSHOT || ! update_option( $option, $state, false ) ) {
			return $this->error( 'migration_snapshot', __( 'Could not save the recovery snapshot. No changes from this batch were applied.', 'glovario' ) );
		}
		return true;
	}

	private function snapshot_bytes( $record ) {
		return strlen( serialize( $record ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Measure a local data-only record using the same encoding as the Options API.
	}

	private function value_excerpt( $value ) {
		return wp_html_excerpt( wp_strip_all_tags( $value, true ), self::VALUE_PREVIEW_LENGTH, '…' );
	}

	public function archived_restore_value_preview( $entry ) {
		if ( 'variable' !== $entry['kind'] || ! isset( $entry['before']['value'] ) ) {
			return null;
		}
		return $this->value_excerpt( $entry['before']['value'] );
	}

	public function archived_value_previews( $journal ) {
		$missing = array();
		$saved = array();
		foreach ( $journal as $entry ) {
			if ( 'variable' !== $entry['kind'] ) {
				continue;
			}
			if ( isset( $entry['value_preview'] ) ) {
				$saved[ $entry['id'] ] = $entry['value_preview'];
			} else {
				$missing[ $entry['id'] ] = $entry['after'];
			}
		}
		foreach ( $this->variables->migration_rows( array_keys( $missing ), Source::MAX_VALUE_BYTES ) as $variable ) {
			// Old journals have no excerpt. Never show a newer value as history.
			if ( $this->matches_variable( $variable, $missing[ $variable['id'] ] ) ) {
				$saved[ $variable['id'] ] = $this->value_excerpt( $variable['value'] );
			}
		}
		return $saved;
	}

	private function plan_fits( $state ) {
		// Reserve room for journal entry fields and the previous rows/bodies before applying.
		$variables = ( 440 + 4 * self::VALUE_PREVIEW_LENGTH ) * count( $state['items'] ) + array_sum( array_column( $state['items'], 'recovery_bytes' ) );
		$posts = 0;
		if ( $state['convert'] ) {
			$posts = (int) ( $state['bytes'] / 2 ) + 400 * count( $state['posts'] ) + ( $state['posts'] ? 250 * LegacyReferences::REPORT_LIMIT : 0 );
			foreach ( $state['posts'] as $post ) {
				$posts += strlen( $post['title'] );
			}
		}
		return $this->snapshot_bytes( $state ) + $variables + $posts <= self::MAX_SNAPSHOT;
	}

	private function oversized_plan() {
		return $this->error( 'migration_too_large', __( 'This migration is too large to recover safely. Select fewer variables and try again.', 'glovario' ) );
	}

	private function hash( $value ) {
		return hash( 'sha256', serialize( $value ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Hash-only comparison with explicit types and lengths.
	}

	private function changed() {
		return $this->error( 'migration_changed', __( 'The source or migration step changed. Refresh the preview before continuing.', 'glovario' ) );
	}

	private function error( $code, $message ) {
		return new \WP_Error( $code, $message );
	}
}
