<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
final class FurniC_Independent_Layout {
	/** Bounded arrangements of independent seats; caller validates all placement rules. */
	static function candidates( $items, $room ) {
		$out = array();
		foreach ( array( 'face', 'line', 'rows', 'grid' ) as $mode ) {
			$pieces = array();
			$x      = 0;
			$y      = 0;
			$col    = 0;
			$prior  = 0;
			foreach ( $items as $i => $m ) {
				$p = array_merge(
					$m,
					array(
						'id'  => $i + 1,
						'rot' => 0,
						'x'   => 0,
						'y'   => 0,
					)
				);
				if ( $mode === 'face' ) {
					if ( $i % 2 === 0 ) {
						if ( $i ) {
							$col += max( $items[ $i - 2 ]['w'], $items[ $i - 1 ]['w'] ) + 20;
						}
						$p['x'] = $col;
					} else {
						$p['x']           = $col;
						$p['y']   = $items[ $i - 1 ]['d'] + 150;
						$p['rot'] = 180;
					}
				} elseif ( $mode === 'line' ) {
					$p['x'] = $x;
					$x     += $p['w'] + 20;
				} elseif ( $mode === 'rows' ) {
					$p['y'] = $y;
					$y += $p['d'] + 150;
				} else {
					if ( $x + $p['w'] > $room['w'] && $x ) {
						$x     = 0;
						$y    += $prior + 150;
						$prior = 0;
					}
					$p['x'] = $x;
					$p['y']  = $y;
					$x      += $p['w'] + 20;
					$prior   = max( $prior, $p['d'] );
				}
				$pieces[] = $p;
			}
			$out[] = $pieces;
		}
		return $out;
	}
}
