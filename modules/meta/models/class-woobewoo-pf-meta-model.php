<?php
/**
 * Product Filter by WBW - WooBeWoo_PF_Meta_Model Class
 *
 * @version 3.4.6
 *
 * @author woobewoo
 */

defined( 'ABSPATH' ) || exit;

class WooBeWoo_PF_Meta_Model extends WooBeWoo_PF_Model {
	private $maxTextLength = 150;
	private $maxKeyLength  = 32;
	public $maxKeySize     = 4;
	private $valsModel     = array();
	private $keysArray     = array();
	private $existMB       = false;
	public $metaVarSuf     = '#wpfvar#';
	public $startLockLimit = 20;

	/**
	 * Whether the current run has set the full-indexing lock (`start_indexing` = 2).
	 *
	 * @version 3.4.6
	 * @since   3.4.6
	 */
	private $indexingLockAcquired = false;

	public function __construct() {
		$this->existMB = function_exists( 'mb_substr' );
		$this->_setTbl( 'meta_data' );
		$this->setIndexes(
			array(
				'product_key' => 'INDEX `product_key` (`product_id`, `key_id`)',
				'key_id'      => 'INDEX `key_id` (`key_id`)',
				'key_dec'     => 'INDEX `key_dec` (`val_dec`, `key_id`)',
				'key_int'     => 'INDEX `key_int` (`val_int`, `key_id`)',
				'val_id'      => 'INDEX `val_id` (`val_id`)',
			)
		);
	}

	private function setKeys() {
		$this->keysArray = array();
		$len             = $this->maxKeySize;
		for ( $k = 2; $k <= $len; $k++ ) {
			$this->keysArray[ 'key' . $k ] = '';
		}
	}

	/**
	 * recalcMetaValues.
	 *
	 * @version 3.4.6
	 */
	public function recalcMetaValues( $productId = 0, $params = array() ) {
		$this->indexingLockAcquired = false;
		$result                     = $this->doRecalcMetaValues( $productId, $params );
		// Release the full-indexing lock taken by this run if it did not finish (errors, nothing to index...).
		if ( $this->indexingLockAcquired ) {
			$optModel = WooBeWoo_PF_Frame::_()->getModule( 'options' )->getModel();
			if ( 2 == $optModel->get( 'start_indexing' ) ) {
				$optModel->save( 'start_indexing', 1 );
			}
			$this->indexingLockAcquired = false;
		}
		if ( ! $result && WooBeWoo_PF_Frame::_()->getModule( 'options' )->getModel()->get( 'logging' ) == 1 ) {
			$logger = wc_get_logger();
			if ( $logger ) {
				$logger->warning( WooBeWoo_PF_Utils::jsonEncode( $this->getErrors() ), array( 'source' => 'wpf-meta-indexing' ) );
			}
		}
		return $result;
	}

	/**
	 * doRecalcMetaValues.
	 *
	 * @version 3.4.6
	 */
	public function doRecalcMetaValues( $productId, $params ) {
		if ( ! empty( $productId ) && ! is_numeric( $productId ) ) {
			return false;
		}
		$isAllProducts = empty( $productId );
		$is_all_keys   = empty( $params );
		$fullRecalc    = $isAllProducts && $is_all_keys;
		$keysModel     = WooBeWoo_PF_Frame::_()->getModule( 'meta' )->getModel( 'meta_keys' );
		$optModel      = WooBeWoo_PF_Frame::_()->getModule( 'options' )->getModel();

		if ( $fullRecalc && $optModel->get( 'start_indexing' ) == 2 ) {
			if ( microtime( true ) - $optModel->getChanged( 'start_indexing' ) > $this->startLockLimit * 60 ) {
				$optModel->save( 'start_indexing', 1 );
			} else {
				$this->pushError( 'Wait. The calculation is already running ...' );
				return false;
			}
		}
		if ( $fullRecalc || $optModel->get( 'start_indexing' ) != 1 ) {
			if ( ! $keysModel->controlFiltersMetaKeys( true ) ) {
				$this->pushError( $keysModel->getErrors() );
				return false;
			}
		}
		if ( $fullRecalc ) {
			$optModel->save( 'start_indexing', 2 );
			$this->indexingLockAcquired = true;
		}

		if ( $is_all_keys ) {
			$params['parent'] = 0;
		}

		$keys = $keysModel->getKeysForRecalc( $params );
		if ( count( $keys ) == 0 ) {
			return true;
		}
		$this->addIndexes();

		$whereProduct = '';

		if ( ! $isAllProducts ) {
			$product = wc_get_product( $productId );
			if ( ! $product ) {
				return false;
			}
			$ids          = $product->get_type() == 'variable' ? $product->get_children() : array();
			$ids[]        = $productId;
			$productList  = ( count( $ids ) > 1 ? ' IN (' . implode( ',', $ids ) . ')' : '=' . $productId );
			$whereProduct = 'product_id' . $productList;
		}

		$isKnownKeyList = true;
		$whereKeys      = $whereProduct;
		if ( ! $is_all_keys ) {
			$list = '';
			foreach ( $keys as $key ) {
				$list .= $key['id'] . ',';
				if ( ! empty( $key['meta_like'] ) ) {
					$isKnownKeyList = false;
				}
			}
			if ( ! empty( $list ) ) {
				$whereKeys .= ( $isAllProducts ? '' : ' AND ' ) . ' key_id IN (' . substr( $list, 0, -1 ) . ')';
			}
		}

		if ( $isKnownKeyList ) {
			if ( $isAllProducts ) {
				$this->dropIndexes();
			}
			if ( ! $this->delete( $whereKeys ) ) {
				return false;
			}
		}
		$valsModel       = WooBeWoo_PF_Frame::_()->getModule( 'meta' )->getModel( 'meta_values' );
		$this->valsModel = $valsModel;

		$from  = ' FROM `#__postmeta` as m INNER JOIN `#__posts` as p ON (p.id=m.post_id)';
		$where = " WHERE p.post_type IN ('product', 'product_variation') AND p.post_status IN('publish','private')" . ( $isAllProducts ? '' : ' AND p.id' . $productList );

		$tempTable  = false;
		if ( $isAllProducts ) {
			$tempTable = WooBeWoo_PF_Frame::_()->getModule( 'woofilters' )->createTemporaryTable( 'wpf_meta_calc', "SELECT id, post_parent, post_type, IF(p.post_type='product_variation',1,0) as is_var, 0 as for_ins FROM `#__posts` as p" . $where );
			$from      = ' FROM `#__postmeta` as m  FORCE INDEX (meta_key) INNER JOIN ' . $tempTable . ' as p ON (p.id=m.post_id)';
			$where     = ' WHERE 1=1';
		}

		$insert        = 'INSERT INTO `@__meta_data` (product_id, is_var, key_id, ';
		$maxKeySize    = $this->maxKeySize;
		$maxTextLength = $this->maxTextLength;
		$this->setKeys();
		$keyRecalc = array();

		$limit            = 1000;
		$maxCountProducts = WooBeWoo_PF_Db::get( 'SELECT count(*) FROM `#__posts` as p ' . $where, 'one' );
		if ( false === $maxCountProducts ) {
			$this->pushError( WooBeWoo_PF_Db::getError() );
			return false;
		}

		$maxCountProducts += 100;
		WooBeWoo_PF_Db::query( 'SET session wait_timeout=600' );
		global $woobewoo_pf_meta_separator;
		$woobewoo_pf_meta_separator = ',';

		foreach ( $keys as $key ) {
			$keyName = $key['meta_key'];
			$isLike  = ! empty( $key['meta_like'] );
			$parent  = $key['id'];

			if ( $isLike ) {
				$keysData = WooBeWoo_PF_Db::get(
					'SELECT DISTINCT meta_key' . ( $isAllProducts ? ' FROM `#__postmeta` as m FORCE INDEX (meta_key) WHERE ' : $from . $where . ' AND ' ) . ' m.meta_key LIKE %s',
					'col',
					ARRAY_A,
					array( $keyName )
				);
				if ( false === $keysData ) {
					$this->pushError( WooBeWoo_PF_Db::getError() );
					return false;
				}
				if ( empty( $keysData ) && $isAllProducts ) {
					if ( ! $keysModel->updateKeyData( $key['id'], array( 'status' => 5 ) ) ) {
						$this->pushError( $keysModel->getErrors() );
						return false;
					}
					continue;
				}
			} else {
				$keysData = array( $keyName );
			}
			foreach ( $keysData as $keyName ) {
				set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
				if ( $this->hasEmojis( $keyName ) ) {
					continue;
				}
				$keyName = str_replace( "'", '', $keyName );
				$keyData = $keysModel->getKeyData( $keyName, true );
				if ( $isLike ) {
					if ( empty( $keyData ) ) {
						$id = $keysModel->saveKeyData(
							array_merge(
								$key,
								array(
									'meta_key'  => $keyName, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
									'meta_like' => 0,
									'parent'    => $key['id'],
									'status'    => 0,
								)
							)
						);
						if ( $id ) {
							$keyData['id'] = $id;
						} else {
							$this->pushError( $keysModel->getErrors() );
							return false;
						}
					}
				}
				if ( empty( $keyData ) ) {
					continue;
				}
				$keyId      = $keyData['id'];
				$status     = empty( $keyData['status'] ) ? 0 : $keyData['status'];
				$needLock   = $isAllProducts;
				$needRecalc = false;
				if ( 2 == $status ) {
					if ( $keysModel->isOldLock( $keyData['lock_duration'] ) ) {
						if ( ! $isAllProducts ) {
							$needRecalc = true;
						}
					} else {
						continue;
					}
				}
				$keyType = $this->controlMetaFieldType( $key['meta_type'], $keyName );
				if ( false === $keyType ) {
					continue;
				}
				if ( $keyType != $key['meta_type'] && $isAllProducts ) {
					$needRecalc = true;
				}

				if ( $needRecalc || $needLock ) {
					if ( ! $keysModel->updateKeyData(
						$keyId,
						array(
							'meta_type' => $keyType,
							'status'    => $needLock ? 2 : 0,
						)
					) ) { // set new lock
						$this->pushError( $keysModel->getErrors() );
						return false;
					}
				}

				if ( ! $isKnownKeyList && ! $this->delete( 'key_id=' . $keyId . ( $isAllProducts ? '' : ' AND ' . $whereProduct ) ) ) {
					return false;
				}
				$isMetaVar  = strpos( $keyName, $this->metaVarSuf ) != false;
				$keyNameVar = str_replace( $this->metaVarSuf, '', $keyName );
				if ( empty( $keyData['taxonomy'] ) ) {
					if ( ! WooBeWoo_PF_Db::query( 'UPDATE @__meta_keys SET taxonomy=%s WHERE id=%d', false, array( $keyNameVar, (int) $keyId ) ) ) {
						return false;
					}
				}

				$calculated = false;
				$func       = 'saveMeta' . $keyName;
				if ( method_exists( $this, $func ) ) {
					if ( $this->$func( $productId, $keyData, $tempTable ) ) {
						$calculated = true;
						$status     = 1;
					} else {
						return false;
					}
				}

				if ( ! $calculated ) {

					$query     = '';
					$whereMeta = $where . " AND m.meta_key='" . esc_sql( $keyName ) . "'";
					if ( $isMetaVar ) {
						$keyDataVar = $keysModel->getKeyData( $keyNameVar, true );
						if ( empty( $keyDataVar ) ) {
							continue;
						}
					} else {
						$keyRecalc[] = $keyId;
					}
					$selectType = ( $tempTable ? 'p.is_var,' : "IF(p.post_type='product_variation',1,0) as is_var," );

					switch ( $keyType ) {
						case 0:
							$join = ' JOIN @__meta_values as v ON (v.key_id=' . ( $isMetaVar ? $keyDataVar['id'] : $keyId ) . ' AND v.value=' . ( $isMetaVar || ! $isAllProducts ? 'CAST(meta_value AS CHAR(' . $maxTextLength . '))' : 'm.meta_value' );
							for ( $k = 2; $k <= $maxKeySize; $k++ ) {
								$join .= ' AND v.key' . $k . "=''";
							}
							$join .= ')';

							if ( $isMetaVar ) {
								$query = $insert . 'val_id) SELECT DISTINCT post_parent,0,' . $keyId . ',v.id' . $from . ' INNER ' . $join . $where . " AND m.meta_key='" . esc_sql( $keyNameVar ) . "' AND p.post_type='product_variation'";
							} else {
								set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
								WooBeWoo_PF_Db::query( 'SET session wait_timeout=600' );

								if ( $isAllProducts ) {
									$query = 'SELECT m.meta_id as id, m.post_id, ' . $selectType . ' CAST(meta_value AS CHAR(' . $maxTextLength . ')) as meta_value' .
										$from . $whereMeta . ( strpos( $keyName, 'attribute_' ) === 0 ? '' : " AND m.meta_value!=''" );

									$tempTableAttr = WooBeWoo_PF_Frame::_()->getModule( 'woofilters' )->createTemporaryTable( 'wpf_meta_calc_attr', $query );
									$query         = 'INSERT IGNORE INTO @__meta_values (key_id, value)' .
										' SELECT DISTINCT ' . $keyId . ',m.meta_value' .
										' FROM ' . $tempTableAttr . ' m LEFT ' . $join .
										' WHERE ISNULL(v.id)';
								} else {
									$query = 'INSERT IGNORE INTO @__meta_values (key_id, value)' .
										' SELECT DISTINCT ' . $keyId . ',CAST(meta_value AS CHAR(' . $maxTextLength . '))' .
										$from . ' LEFT ' . $join .
										$whereMeta . ' AND ISNULL(v.id)' . ( strpos( $keyName, 'attribute_' ) === 0 ? '' : " AND m.meta_value!=''" );
								}
								if ( WooBeWoo_PF_Db::query( $query ) ) {
									if ( $isAllProducts ) {
										$query = $insert . 'val_id) SELECT post_id, is_var, ' . $keyId . ',v.id FROM ' . $tempTableAttr . ' as m INNER ' . $join;
									} else {
										$query = $insert . 'val_id) SELECT post_id,' . $selectType . $keyId . ',v.id' . $from . ' INNER ' . $join . $whereMeta;
									}
								} else {
									$this->pushError( WooBeWoo_PF_Db::getError() );
									return false;
								}
							}

							break;
						case 1:
							$addWhere = ( in_array( $keyName, array( '_price', '_sale_price' ), true ) ) ? '' : ' AND m.meta_value <> ""';
							$query    = "{$insert} val_dec ) SELECT post_id, {$selectType} {$keyId}, CAST( REPLACE( meta_value, ',', '.') AS DECIMAL(19,4)) {$from} {$whereMeta} {$addWhere}";
							break;
						case 2:
							$query = "{$insert} val_int ) SELECT post_id, {$selectType} {$keyId}, CAST( meta_value AS SIGNED ) {$from} {$whereMeta}";
							break;
						case 3:
							$query = "{$insert} val_int, val_dec ) SELECT post_id, {$selectType} {$keyId}, ROUND( CAST(meta_value AS DECIMAL(19,4))), CAST( meta_value AS DECIMAL( 19,4 ) ) {$from} {$whereMeta}";
							break;
						case 5:
						case 7:
						case 8:
						case 9:
							$valsModel->selectMetaValues( $keyId );
							$offset = 0;
							if ( ! $isKnownKeyList ) {
								$this->dropIndexes();
							}
							$valsModel->dropIndexes();

							$limitQuery = 'SELECT post_id, ' . $selectType . ' meta_value' . $from . $whereMeta . ' ORDER BY meta_id LIMIT ';
							do {
								$data = WooBeWoo_PF_Db::get( $limitQuery . $offset . ',' . $limit );
								if ( false === $data ) {
									$this->pushError( WooBeWoo_PF_Db::getError() );
									return false;
								}
								$j            = 0;
								$lastData     = count( $data ) - 1;
								$insertValues = '';
								foreach ( $data as $k => $values ) {
									if ( 5 == $keyType ) {
										$valuesArr = empty( $values['meta_value'] ) ? false : explode( $woobewoo_pf_meta_separator, $values['meta_value'] );
									} else {
										$valuesArr = ( 7 == $keyType ? $values['meta_value'] : ( is_serialized( $values['meta_value'] ) ? @unserialize( $values['meta_value'], array( 'allowed_classes' => false ) ) : $values['meta_value'] ) );
									}
									if ( is_array( $valuesArr ) ) {
										++$j;

										if ( 9 == $keyType || 5 == $keyType ) {
											$insValues = $this->saveMetaList( $keyId, $values['post_id'], $values['is_var'], $valuesArr );
										} else {
											$insValues = $this->saveMetaArray( $keyName, $keyId, $values['post_id'], $values['is_var'], $valuesArr );
										}
										if ( false === $insValues ) {
											return false;
										}
										if ( ! empty( $insValues ) ) {
											$insertValues .= $insValues;
										}
									}
									if ( $j >= 10 || $k >= $lastData ) {
										if ( ! empty( $insertValues ) ) {
											if ( ! WooBeWoo_PF_Db::query( $insert . ' val_id) VALUES ' . substr( $insertValues, 0, -1 ) ) ) {
												$this->pushError( WooBeWoo_PF_Db::getError() );
												return false;
											}
										}
										$insertValues = '';
										$j            = 0;
									}
								}
								$offset += $limit;
							} while ( ! empty( $data ) && ( $maxCountProducts >= $offset ) && ( count( $data ) >= $limit ) );
							$status = 1;

							if ( ! $isKnownKeyList ) {
								$this->addIndexes();
							}
							$valsModel->addIndexes();
							break;

						default:
							$status = 10;
							break;
					}
					if ( ! empty( $query ) ) {
						if ( WooBeWoo_PF_Db::query( $query ) ) {
							$status = 1;
						} else {
							$this->pushError( WooBeWoo_PF_Db::getError() );
							$this->pushError( $query );
							return false;
						}
					}
					$func = 'afterCalcMeta' . $keyName;
					if ( method_exists( $this, $func ) ) {
						if ( ! $this->$func( $productId, $keyData, $tempTable ) ) {
							return false;
						}
					}
				}
				if ( $isAllProducts && ! $keysModel->updateKeyData( $keyId, array( 'status' => $status ) ) ) {
					$this->pushError( $keysModel->getErrors() );
					return false;
				}
			}
			if ( $isLike ) {
				$keysModel->updateKeyData( $parent, array( 'status' => 1 ) );
			}
		}
		set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
		if ( ! $this->addIndexes() ) {
			return false;
		}
		if ( ! $this->addCompatibilities( $productId, $tempTable ) ) {
			return false;
		}

		if ( ! empty( $keyRecalc ) ) {
			$attrKey   = $keysModel->getKeyData( '_product_attributes' );
			$keys      = $this->keysArray;
			$parentKey = $keysModel->getKeyData( 'attribute_%' );
			if ( ! empty( $attrKey ) && in_array( $attrKey['id'], $keyRecalc ) && ! empty( $parentKey ) ) {
				$attrKeyId   = $attrKey['id'];
				$parentKeyId = $parentKey['id'];

				$attributes = WooBeWoo_PF_Db::get(
					"SELECT key3, id, value FROM @__meta_values WHERE key_id=%d AND key2='is_variation' AND key4=''",
					'all',
					ARRAY_A,
					array( (int) $attrKeyId )
				);

				$attrIds    = array();
				$varIds     = array();
				foreach ( $attributes as $k => $data ) {
					$key               = $data['key3'];
					$id                = $data['id'];
					$attrIds[ $key ][] = $id;
					if ( 1 == $data['value'] ) {
						$varIds[ $key ] = $id;
					}
				}
				foreach ( $attrIds as $key => $ids ) {
					set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
					$keyName = 'attribute_' . $key;
					$keyData = $keysModel->getKeyData( $keyName, false );
					if ( empty( $keyData ) ) {
						$keyId = $keysModel->saveKeyData(
							array_merge(
								$parentKey,
								array(
									'meta_key'  => $keyName, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
									'meta_like' => 0,
									'parent'    => $parentKeyId,
									'status'    => 0,
								)
							)
						);
					} else {
						$keyId = $keyData['id'];
					}
					$isNew = false;
					$valId = $valsModel->getMetaValueId( $keyId, '', $keys );
					if ( empty( $valId ) ) {
						$valsModel->resetMetaValues();
						$valId = $valsModel->insertValueId( $keyId, $keys, '' );
						$isNew = true;
					}
					if ( empty( $valId ) ) {
						$this->pushError( $valsModel->getErrors() );
						return false;
					}
					if ( isset( $varIds[ $key ] ) ) {
						$query = 'DELETE d FROM @__meta_data as d' .
							' INNER JOIN ' . ( $tempTable ? $tempTable : ' `#__posts` ' ) . ' as p ON (p.id=d.product_id)' .
							' INNER JOIN `#__posts` as pp ON (pp.id=p.post_parent)' .
							' LEFT JOIN @__meta_data as mp ON (mp.product_id=pp.id AND mp.key_id=' . $attrKeyId . ' AND mp.val_id=' . $varIds[ $key ] . ')' .
							$where . " AND p.post_type='product_variation' AND d.key_id=" . $keyId . ' AND d.is_var=1 AND ISNULL(mp.id)';
					} else {
						$query = 'DELETE d FROM @__meta_data as d' .
							' INNER JOIN ' . ( $tempTable ? $tempTable : ' `#__posts` ' ) . ' as p ON (p.id=d.product_id)' .
							$where . " AND p.post_type='product_variation' AND d.key_id=" . $keyId . ' AND d.is_var=1';
					}
					if ( ! WooBeWoo_PF_Db::query( $query ) ) {
						$this->pushError( WooBeWoo_PF_Db::getError() );
						return false;
					}

					$query = $insert . 'val_id) SELECT p.id,1,' . $keyId . ',' . $valId .
						' FROM ' . ( $tempTable ? $tempTable : ' `#__posts` ' ) . ' as p' .
						' INNER JOIN `#__posts` as pp ON (pp.id=p.post_parent)' .
						' INNER JOIN @__meta_data as mp ON (mp.product_id=pp.id AND mp.key_id=' . $attrKeyId . ' AND mp.val_id IN (' . implode( ',', $ids ) . '))' .
						' LEFT JOIN @__meta_data as m ON (m.product_id=p.id AND m.key_id=' . $keyId . ')' .
						$where . " AND p.post_type='product_variation' AND ISNULL(m.id)";
					if ( WooBeWoo_PF_Db::query( $query ) ) {
						if ( $isNew && ! $keysModel->updateKeyData( $keyId, array( 'status' => 1 ) ) ) {
							$this->pushError( $keysModel->getErrors() );
							return false;
						}
					} else {
						$this->pushError( WooBeWoo_PF_Db::getError() );
						return false;
					}
				}
			}
			set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged

			// All keys: full recalculation on a full re-index, only this product's values on a product update.
			if ( $is_all_keys ) {
				$counts_ok = $isAllProducts ? $valsModel->recalcValuesCount( array(), true ) : $valsModel->recalcProductValuesCount( $productId );
			} else {
				$counts_ok = $valsModel->recalcValuesCount( $keyRecalc );
			}
			if ( ! $counts_ok ) {
				$this->pushError( $valsModel->getErrors() );
				return false;
			}
		}
		if ( $fullRecalc ) {
			$optimizeTables = array( 'meta_data', 'meta_values', 'meta_values_bk' );
			foreach ( $optimizeTables as $table ) {
				WooBeWoo_PF_Db::query( 'OPTIMIZE TABLE `@__' . $table . '`' );
			}
			$optModel->save( 'start_indexing', 1 );
		}

		return true;
	}

	public function saveMetaArray( $keyName, $keyId, $productId, $isVar, $data ) {
		$func = 'saveMetaArray' . $keyName;
		if ( method_exists( $this, $func ) ) {
			return $this->$func( $keyId, $productId, $isVar, $data );
		}
		$insert     = '';
		$queryValue = '(' . $productId . ',' . $isVar . ',' . $keyId . ',';
		$keys       = $this->keysArray;
		$valsModel  = $this->valsModel;
		foreach ( $data as $k2 => $v2 ) {
			$keys['key2'] = $this->getCutKeyValue( $k2 );
			if ( is_array( $v2 ) ) {
				foreach ( $v2 as $k3 => $v3 ) {
					$keys['key3'] = $this->getCutKeyValue( $k3 );
					if ( is_array( $v3 ) ) {
						foreach ( $v3 as $k4 => $v4 ) {
							$keys['key4'] = $this->getCutKeyValue( $k4 );
							$id           = $valsModel->insertValueId( $keyId, $keys, is_array( $v4 ) ? $this->getCutTextValue( json_encode( $v4 ), false ) : $this->getCutTextValue( $v4 ) );
							if ( $id ) {
								$insert .= $queryValue . $id . '),';
							}
						}
					} else {
						$id = $valsModel->insertValueId( $keyId, $keys, $this->getCutTextValue( $v3 ) );
						if ( $id ) {
							$insert .= $queryValue . $id . '),';
						}
					}
				}
			} else {
				$id = $valsModel->insertValueId( $keyId, $keys, $this->getCutTextValue( $v2 ) );
				if ( $id ) {
					$insert .= $queryValue . $id . '),';
				}
			}
		}

		return $insert;
	}

	public function saveMetaList( $keyId, $productId, $isVar, $data ) {
		$insert     = '';
		$queryValue = '(' . $productId . ',' . $isVar . ',' . $keyId . ',';
		$keys       = $this->keysArray;
		$valsModel  = $this->valsModel;
		foreach ( $data as $k => $v ) {
			$id = $valsModel->insertValueId( $keyId, $keys, is_array( $v ) ? $this->getCutTextValue( json_encode( $v ), false ) : $this->getCutTextValue( $v ) );
			if ( $id ) {
				$insert .= $queryValue . $id . '),';
			}
		}
		return $insert;
	}

	public function saveMetaArray_product_attributes( $keyId, $productId, $isVar, $data ) {
		$insert     = '';
		$queryValue = '(' . $productId . ',' . $isVar . ',' . $keyId . ',';
		$keys       = $this->keysArray;
		$valsModel  = $this->valsModel;
		foreach ( $data as $k2 => $v2 ) {
			$keys['key3'] = $this->getCutKeyValue( $k2 );
			$keys['key2'] = 'is_variation';
			$id           = $valsModel->insertValueId( $keyId, $keys, ( isset( $v2['is_variation'] ) && '1' == $v2['is_variation'] ? 1 : 0 ) );
			if ( $id ) {
				$insert .= $queryValue . $id . '),';
			} else {
				$this->pushError( $valsModel->getErrors() );
				return false;
			}

			if ( is_array( $v2 ) && isset( $v2['is_taxonomy'] ) && ( '1' != $v2['is_taxonomy'] ) && ! empty( $v2['value'] ) ) {
				$values       = explode( '|', $v2['value'] );
				$keys['key2'] = 'local';
				foreach ( $values as $value ) {
					$value = trim( $value );
					if ( ! empty( $value ) ) {
						$id = $valsModel->insertValueId( $keyId, $keys, $this->getCutTextValue( $value ) );
						if ( $id ) {
							$insert .= $queryValue . $id . '),';
						} else {
							$this->pushError( $valsModel->getErrors() );
							return false;
						}
					}
				}
			}
		}
		return $insert;
	}


	public function getCutTextValue( $str, $cut = true ) {
		if ( $this->existMB ) {
			if ( mb_strlen( $str ) > $this->maxTextLength ) {
				return $cut ? mb_substr( $str, 0, $this->maxTextLength ) : '';
			}
		} elseif ( strlen( $str ) > $this->maxTextLength ) {
				return $cut ? substr( $str, 0, $this->maxTextLength ) : '';
		}
		return $str;
	}

	public function getCutKeyValue( $str, $cut = true ) {
		if ( $this->existMB ) {
			if ( mb_strlen( $str ) > $this->maxKeyLength ) {
				return $cut ? mb_substr( $str, 0, $this->maxKeyLength ) : '';
			}
		} elseif ( strlen( $str ) > $this->maxKeyLength ) {
				return $cut ? substr( $str, 0, $this->maxKeyLength ) : '';
		}
		return $str;
	}

	/**
	 * saveMeta_wpf_product_type.
	 *
	 * @version 3.4.0
	 */
	public function saveMeta_wpf_product_type( $productId, $keyData, $tempTable ) {
		$keyId = $keyData['id'];
		$keys  = array();
		for ( $k = $this->maxKeySize; $k >= 2; $k-- ) {
			$keys[ 'key' . $k ] = '';
		}

		$values = array_flip( $this->valsModel->getKeyValueIds( $keyId, $keys, true ) );

		$avariable = array( 'variable', 'single', 'variation' );
		foreach ( $avariable as $value ) {
			if ( ! isset( $values[ $value ] ) ) {
				$keys['key_id']   = $keyId;
				$keys['value']    = $value;
				$values[ $value ] = $this->valsModel->insert( $keys );
				if ( ! $values[ $value ] ) {
					return false;
				}
			}
		}

		$query = 'INSERT INTO @__meta_data (product_id, is_var, key_id, val_id)' .
			' SELECT DISTINCT p.id, ' . ( $tempTable ? 'p.is_var,' : "IF(p.post_type='product_variation',1,0) as is_var," ) . $keyId . ',' .
			' CASE WHEN p.post_parent>0 THEN ' . $values['variation'] .
			" WHEN EXISTS(SELECT 1 FROM `#__posts` as pa WHERE pa.post_parent=p.ID AND pa.post_type='product_variation' LIMIT 1) THEN " . $values['variable'] . ' ELSE ' . $values['single'] . ' END' .
			' FROM ' . ( $tempTable ? $tempTable : ' `#__posts` ' ) . ' as p' .
			' WHERE ' . ( $tempTable ? '1=1' : " p.post_type IN ('product','product_variation') AND p.post_status IN('publish', 'private')" ) . ( empty( $productId ) ? '' : ' AND p.id=' . $productId );

		if ( ! WooBeWoo_PF_Db::query( $query ) ) {
			$this->pushError( WooBeWoo_PF_Db::getError() );
			return false;
		}
		return true;
	}

	/**
	 * afterCalcMeta_stock_status.
	 *
	 * @version 3.4.0
	 */
	public function afterCalcMeta_stock_status( $productId, $keyData, $tempTable ) {
		$groupedTerm = get_term_by( 'name', 'grouped', 'product_type', ARRAY_A );
		if ( $groupedTerm && ! empty( $groupedTerm['term_id'] ) ) {
			$grId          = $groupedTerm['term_id'];
			$keyId         = $keyData['id'];
			$instockId     = $this->valsModel->getMetaValueId( $keyId, 'instock' );
			$outofstockId  = $this->valsModel->getMetaValueId( $keyId, 'outofstock' );
			$query         = 'SELECT 1 FROM @__meta_data WHERE key_id=' . $keyId . ' AND val_id!=' . $outofstockId . ' AND product_id IN ';
			$updateO       = 'UPDATE @__meta_data SET val_id=' . $outofstockId . ' WHERE key_id=' . $keyId . ' AND val_id!=' . $outofstockId . ' AND product_id IN ';
			$updateI       = 'UPDATE @__meta_data SET val_id=' . $instockId . ' WHERE key_id=' . $keyId . ' AND val_id!=' . $instockId . ' AND product_id IN ';
			$controlBundle = WooBeWoo_PF_Frame::_()->getModule( 'options' )->getModel()->get( 'index_group_bundle' ) == 1;

			$limit      = 500;
			$offset     = 0;
			$limitQuery = ' SELECT p.id, m.meta_id, m.meta_value' .
				' FROM ' . ( $tempTable ? $tempTable : ' `#__posts` ' ) . ' as p' .
				' INNER JOIN `#__term_relationships` AS tr ON (tr.`object_id`=p.ID AND tr.`term_taxonomy_id`=' . $grId . ') ' .
				" INNER JOIN `#__postmeta` as m ON (m.post_id=p.ID AND m.meta_key='_children' AND m.meta_value!='')" .
				' ORDER BY meta_id LIMIT ';
			do {
				$q    = $limitQuery . $offset . ',' . $limit;
				$data = WooBeWoo_PF_Db::get( $q, 0 );
				if ( false === $data ) {
					$this->pushError( WooBeWoo_PF_Db::getError() );
					$this->pushError( $q );
					return false;
				}
				$listIdsO = '';
				$listIdsI = '';
				foreach ( $data as $k => $values ) {
					$valuesArr = ( is_serialized( $values['meta_value'] ) ? @unserialize( $values['meta_value'], array( 'allowed_classes' => false ) ) : $values['meta_value'] );
					if ( is_array( $valuesArr ) ) {
						if ( $controlBundle ) {
							$vars = array();
							foreach ( $valuesArr as $vId ) {
								$child = wc_get_product( $vId );
								if ( $child->get_type() != 'bundle' ) {
									$vars[] = $vId;
								}
							}
						} else {
							$vars = $valuesArr;
						}
						if ( empty( $vars ) ) {
							continue;
						}

						$q     = $query . '(' . implode( ',', WooBeWoo_PF_Utils::controlNumericValues( $vars, 'id' ) ) . ') LIMIT 1';
						$exist = WooBeWoo_PF_Db::get( $q, 'one' );
						if ( false === $exist ) {
							$this->pushError( WooBeWoo_PF_Db::getError() );
							$this->pushError( $q );
							return false;
						}
						if ( is_null( $exist ) ) {
							$listIdsO .= $values['id'] . ',';
						} else {
							$listIdsI .= $values['id'] . ',';
						}
					}
				}
				if ( ! empty( $listIdsO ) ) {
					$q = $updateO . '(' . substr( $listIdsO, 0, -1 ) . ')';
					if ( ! WooBeWoo_PF_Db::query( $q ) ) {
						$this->pushError( WooBeWoo_PF_Db::getError() );
						$this->pushError( $q );
						return false;
					}
				}
				if ( ! empty( $listIdsI ) ) {
					$q = $updateI . '(' . substr( $listIdsI, 0, -1 ) . ')';
					if ( ! WooBeWoo_PF_Db::query( $q ) ) {
						$this->pushError( WooBeWoo_PF_Db::getError() );
						$this->pushError( $q );
						return false;
					}
				}
				$offset += $limit;
			} while ( ! empty( $data ) && ( count( $data ) >= $limit ) );
		}
		return true;
	}

	/**
	 * optimizeMetaTables.
	 *
	 * @version 3.4.0
	 */
	public function optimizeMetaTables() {
		$optimizeTables = array( 'meta_data', 'meta_values', 'meta_values_bk' );
		foreach ( $optimizeTables as $table ) {
			$table = WooBeWoo_PF_Db::sanitizeIdentifier( $table );
			if ( ! WooBeWoo_PF_Db::query( 'OPTIMIZE TABLE `@__' . $table . '`' ) ) {
				$this->pushError( WooBeWoo_PF_Db::getError() );
				return false;
			}
		}

		return true;
	}

	/**
	 * addCompatibilities.
	 *
	 * @version 3.4.0
	 */
	public function addCompatibilities( $productId, $tempTable ) {
		if ( class_exists( 'WC_Measurement_Price_Calculator' ) ) {
			$keysModel    = WooBeWoo_PF_Frame::_()->getModule( 'meta' )->getModel( 'meta_keys' );
			$keyData      = $keysModel->getKeyData( '_price', false );
			$keyPrice     = empty( $keyData ) ? false : $keyData['id'];
			$keyData      = $keysModel->getKeyData( '_sale_price', false );
			$keySalePrice = empty( $keyData ) ? false : $keyData['id'];
			if ( ! $keyPrice || ! $keySalePrice ) {
				return true;
			}
			$isOne = false;
			if ( $tempTable ) {
				$tempTable = WooBeWoo_PF_Db::sanitizeIdentifier( $tempTable );
				$ids = WooBeWoo_PF_Db::get( 'SELECT id FROM ' . $tempTable, 'col' );
			} else {
				$product = wc_get_product( $productId );
				if ( ! $product ) {
					return true;
				}
				$ids = array( $productId );
				if ( $product->get_type() == 'variable' ) {
					$ids = array_merge( $ids, $product->get_children() );
				} else {
					$isOne = true;
				}
			}
			if ( empty( $ids ) ) {
				return true;
			}
			$query       = 'UPDATE @__meta_data SET val_dec=';
			$whPrice     = ' WHERE key_id=' . $keyPrice . ' AND product_id=';
			$whSalePrice = ' WHERE key_id=' . $keySalePrice . ' AND product_id=';
			foreach ( $ids as $id ) {
				if ( ! $isOne ) {
					$product = wc_get_product( $id );
					if ( ! $product ) {
						return true;
					}
				}
				$price     = '';
				$salePrice = '';
				$settings  = new \WC_Price_Calculator_Settings( $product );

				// user-defined calculator with pricing rules enabled (nothing needs to be changed for user-defined calculators with no pricing rules)
				if ( $settings->pricing_rules_enabled() ) {
					$price     = $settings->get_pricing_rules_maximum_price();
					$salePrice = $settings->pricing_rules_is_on_sale() ? $settings->get_pricing_rules_maximum_sale_price() : '';

				// quantity calculator with per unit pricing
				} elseif ( $settings->is_quantity_calculator_enabled() && \WC_Price_Calculator_Product::pricing_per_unit_enabled( $product ) ) {
					$measurement = null;

					// for variable products we must synchronize price levels to our per unit price
					if ( $product->is_type( 'variable' ) ) {
						// synchronize to the price per unit pricing
						\WC_Price_Calculator_Product::variable_product_sync( $product, $settings );

						// save the original price and remove the filter that we're currently within, to avoid an infinite loop
						$price     = $product->get_variation_price( 'min' );
						$salePrice = $product->get_variation_sale_price( 'min' );

						// restore the original values
						\WC_Price_Calculator_Product::variable_product_unsync( $product );

						// all other product types
					} else {
						$measurement = \WC_Price_Calculator_Product::get_product_measurement( $product, $settings );
						if ( $measurement ) {
							$measurement->set_unit( $settings->get_pricing_unit() );
							$measurementValue = $measurement ? $measurement->get_value() : null;

							if ( $measurement && $measurementValue ) {
								// convert to price per unit
								$price     = floatval( $product->get_price( 'edit' ) ) / $measurementValue;
								$salePrice = floatval( $product->get_sale_price( 'edit' ) ) / $measurementValue;
							}
						}
					}
				}
				if ( ! empty( $price ) ) {
					$q = $query . round( $price, 4 ) . $whPrice . $id;
					if ( ! WooBeWoo_PF_Db::query( $q ) ) {
						$this->pushError( WooBeWoo_PF_Db::getError() );
						$this->pushError( $q );
						return false;
					}
				}
				if ( ! empty( $salePrice ) ) {
					$q = $query . round( $salePrice, 4 ) . $whSalePrice . $id;
					if ( ! WooBeWoo_PF_Db::query( $q ) ) {
						$this->pushError( WooBeWoo_PF_Db::getError() );
						$this->pushError( $q );
						return false;
					}
				}
			}
		}
		return true;
	}

	public function hasEmojis( $string ) {
		$emojis_regex = '/[\x{1F600}-\x{1F64F}\x{2700}-\x{27BF}\x{1F680}-\x{1F6FF}\x{24C2}-\x{1F251}\x{1F30D}-\x{1F567}\x{1F900}-\x{1F9FF}\x{1F300}-\x{1F5FF}\x{1FA70}-\x{1FAF6}]/u';
		preg_match( $emojis_regex, $string, $matches );
		return ( empty( $matches ) ? false : true );
	}

	/**
	 * controlMetaFieldType.
	 *
	 * @version 3.4.0
	 */
	public function controlMetaFieldType( $metaType, $keyName ) {
		if ( 'wcb2b_product_group_prices' == $keyName ) {
			$metaType = 8;
		}

		return WooBeWoo_PF_Dispatcher::applyFilters( 'getMetaFieldType', $metaType, $keyName );
	}

	public function saveMetaArraywcb2b_product_group_prices( $keyId, $productId, $isVar, $data ) {
		$insert     = '';
		$queryValue = '(' . $productId . ',' . $isVar . ',' . $keyId . ',';
		$keys       = $this->keysArray;
		$valsModel  = $this->valsModel;
		foreach ( $data as $k2 => $v2 ) {
			$keys['key2'] = $this->getCutKeyValue( $k2 );
			if ( is_array( $v2 ) ) {
				$v  = ! empty( $v2['sale_price'] ) ? $v2['sale_price'] : ( empty( $v2['regular_price'] ) ? '0' : $v2['regular_price'] );
				$id = $valsModel->insertValueId( $keyId, $keys, round( $v, 2 ) );
				if ( $id ) {
					$insert .= $queryValue . $id . '),';
				}
			}
		}
		return $insert;
	}
}
