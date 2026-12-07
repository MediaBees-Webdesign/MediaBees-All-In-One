<?php
/**
 * Stammdateien: KI-Crawler-Regeln für die robots.txt (Content Signals + Bot-Gruppen).
 *
 * Der Block wird an die ausgelieferte robots.txt angehängt; der eigene Text bleibt unangetastet.
 * Zusätzlich bekommt jede vorhandene Gruppe eine Zeile „Content-Signal“, weil ein Crawler nur
 * die Regeln seiner eigenen Gruppe liest.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Root_Files;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * KI-Crawler-Regeln.
 */
final class Ai_Rules {

	public const BEGIN = '# BEGIN MB All-In-One KI-Regeln';
	public const END   = '# END MB All-In-One KI-Regeln';

	/**
	 * Voreinstellungen.
	 */
	public const PRESETS = array( 'recommended', 'allow', 'block' );

	/**
	 * Crawler, die Inhalte für das Training von KI-Modellen sammeln.
	 * Amazonbot fehlt bewusst (auch für Alexa-Antworten genutzt).
	 */
	public const TRAINING_BOTS = array(
		'GPTBot',
		'ClaudeBot',
		'Google-Extended',
		'Applebot-Extended',
		'CCBot',
		'Bytespider',
		'meta-externalagent',
		'cohere-training-data-crawler',
	);

	/**
	 * Crawler für KI-Suche und Abruf auf Nutzer-Anfrage (nur bei „Alle KI-Bots sperren“).
	 */
	public const ANSWER_BOTS = array(
		'OAI-SearchBot',
		'ChatGPT-User',
		'Claude-SearchBot',
		'Claude-User',
		'PerplexityBot',
		'Perplexity-User',
		'meta-externalfetcher',
		'DuckAssistBot',
		'MistralAI-User',
		'Amazonbot',
	);

	/**
	 * Beschriftungen der Voreinstellungen.
	 *
	 * @return array<string, array{0:string, 1:string}>
	 */
	public static function presets(): array {
		return array(
			'recommended' => array(
				__( 'Empfohlen: KI-Training sperren', 'mediabees-all-in-one' ),
				__( 'Suchmaschinen und KI-Antworten (ChatGPT-Suche, Claude, Perplexity) dürfen die Seite lesen und verlinken, das Training von KI-Modellen ist untersagt.', 'mediabees-all-in-one' ),
			),
			'allow'       => array(
				__( 'Alles erlauben', 'mediabees-all-in-one' ),
				__( 'Auch das Training von KI-Modellen ist ausdrücklich erlaubt.', 'mediabees-all-in-one' ),
			),
			'block'       => array(
				__( 'Alle KI-Bots sperren', 'mediabees-all-in-one' ),
				__( 'Nur klassische Suchmaschinen. Die Seite taucht dann auch nicht als Quelle in KI-Antworten auf.', 'mediabees-all-in-one' ),
			),
		);
	}

	/**
	 * Content-Signal je Voreinstellung.
	 *
	 * @param string $preset Voreinstellung.
	 */
	public static function signal( string $preset ): string {
		switch ( $preset ) {
			case 'allow':
				return 'search=yes, ai-input=yes, ai-train=yes';
			case 'block':
				return 'search=yes, ai-input=no, ai-train=no';
			default:
				return 'search=yes, ai-input=yes, ai-train=no';
		}
	}

	/**
	 * Gesperrte Bots je Voreinstellung.
	 *
	 * @param string $preset Voreinstellung.
	 * @return string[]
	 */
	public static function blocked_bots( string $preset ): array {
		switch ( $preset ) {
			case 'allow':
				return array();
			case 'block':
				return array_merge( self::TRAINING_BOTS, self::ANSWER_BOTS );
			default:
				return self::TRAINING_BOTS;
		}
	}

	/**
	 * Regeln auf eine robots.txt anwenden.
	 *
	 * @param string $robots Bisheriger Inhalt.
	 * @param string $preset Voreinstellung.
	 */
	public static function apply( string $robots, string $preset ): string {
		$preset = in_array( $preset, self::PRESETS, true ) ? $preset : 'recommended';
		$signal = 'Content-Signal: ' . self::signal( $preset );
		$lines  = preg_split( '/\r\n|\r|\n/', self::strip( $robots ) );
		$lines  = is_array( $lines ) ? $lines : array();
		$out    = array();
		$count  = count( $lines );
		$has_all = false;

		for ( $i = 0; $i < $count; $i++ ) {
			$line = $lines[ $i ];
			$out[] = $line;
			if ( ! self::is_agent( $line ) ) {
				continue;
			}
			// Weitere User-agent-Zeilen derselben Gruppe übernehmen.
			$agents = array( self::agent( $line ) );
			while ( $i + 1 < $count && ( self::is_agent( $lines[ $i + 1 ] ) || self::is_comment_or_blank( $lines[ $i + 1 ] ) && self::next_is_agent( $lines, $i + 1 ) ) ) {
				++$i;
				$out[] = $lines[ $i ];
				if ( self::is_agent( $lines[ $i ] ) ) {
					$agents[] = self::agent( $lines[ $i ] );
				}
			}
			if ( in_array( '*', $agents, true ) ) {
				$has_all = true;
			}
			if ( ! self::group_has_signal( $lines, $i + 1 ) ) {
				$out[] = $signal;
			}
		}

		$text  = rtrim( implode( "\n", $out ) );
		$block = array( self::BEGIN );
		$block[] = '# Content signals: search = search index and links,';
		$block[] = '# ai-input = use in AI answers, ai-train = training AI models.';
		$block[] = '# Restrictions are an express reservation of rights under';
		$block[] = '# Article 4 of Directive (EU) 2019/790 (Germany: § 44b UrhG).';
		if ( ! $has_all ) {
			$block[] = 'User-agent: *';
			$block[] = $signal;
			$block[] = 'Allow: /';
			$block[] = '';
		}
		$bots = self::blocked_bots( $preset );
		if ( $bots ) {
			foreach ( $bots as $bot ) {
				$block[] = 'User-agent: ' . $bot;
			}
			$block[] = 'Disallow: /';
		}
		$block[] = self::END;

		return ( '' !== $text ? $text . "\n\n" : '' ) . implode( "\n", $block ) . "\n";
	}

	/**
	 * Nur der angehängte Block (für die Anzeige unter dem Editor).
	 *
	 * @param string $robots Eigener Inhalt.
	 * @param string $preset Voreinstellung.
	 */
	public static function block( string $robots, string $preset ): string {
		$full  = self::apply( $robots, $preset );
		$start = strpos( $full, self::BEGIN );
		return false === $start ? '' : trim( substr( $full, $start ) );
	}

	/**
	 * Eigenen Block entfernen (falls schon enthalten).
	 *
	 * @param string $robots Inhalt.
	 */
	public static function strip( string $robots ): string {
		$pattern = '/\n?' . preg_quote( self::BEGIN, '/' ) . '.*?' . preg_quote( self::END, '/' ) . '\n?/s';
		return (string) preg_replace( $pattern, "\n", $robots );
	}

	/**
	 * Enthält eine robots.txt schon KI-Regeln (eigene oder fremde)?
	 *
	 * @param string $robots Inhalt.
	 * @return string '' (keine), 'train_blocked' (Training gesperrt), 'train_allowed' (ausdrücklich erlaubt).
	 */
	public static function detect( string $robots ): string {
		$agent   = array();
		$in_rules = false;
		$found   = '';
		foreach ( preg_split( '/\r\n|\r|\n/', $robots ) as $raw ) {
			$line = trim( (string) preg_replace( '/#.*$/', '', $raw ) );
			if ( '' === $line ) {
				continue;
			}
			if ( preg_match( '/^user-agent\s*:\s*(.+)$/i', $line, $m ) ) {
				if ( $in_rules ) {
					$agent    = array();
					$in_rules = false;
				}
				$agent[] = strtolower( trim( $m[1] ) );
				continue;
			}
			$in_rules = true;
			if ( preg_match( '/^content-signal\s*:\s*(.+)$/i', $line, $m ) ) {
				if ( preg_match( '/ai-train\s*=\s*no/i', $m[1] ) ) {
					return 'train_blocked';
				}
				if ( preg_match( '/ai-train\s*=\s*yes/i', $m[1] ) ) {
					$found = 'train_allowed';
				}
				continue;
			}
			if ( preg_match( '#^disallow\s*:\s*/\s*$#i', $line ) && in_array( 'gptbot', $agent, true ) ) {
				return 'train_blocked';
			}
		}
		return $found;
	}

	/**
	 * Ist die Zeile „User-agent: …“?
	 *
	 * @param string $line Zeile.
	 */
	private static function is_agent( string $line ): bool {
		return 1 === preg_match( '/^\s*user-agent\s*:/i', $line );
	}

	/**
	 * Wert einer User-agent-Zeile.
	 *
	 * @param string $line Zeile.
	 */
	private static function agent( string $line ): string {
		return trim( (string) preg_replace( '/#.*$/', '', (string) preg_replace( '/^\s*user-agent\s*:/i', '', $line ) ) );
	}

	/**
	 * Kommentar oder Leerzeile?
	 *
	 * @param string $line Zeile.
	 */
	private static function is_comment_or_blank( string $line ): bool {
		$line = trim( $line );
		return '' === $line || '#' === $line[0];
	}

	/**
	 * Folgt nach Kommentaren/Leerzeilen direkt wieder eine User-agent-Zeile?
	 *
	 * @param string[] $lines Zeilen.
	 * @param int      $from  Index.
	 */
	private static function next_is_agent( array $lines, int $from ): bool {
		$count = count( $lines );
		for ( $j = $from; $j < $count; $j++ ) {
			if ( self::is_comment_or_blank( $lines[ $j ] ) ) {
				continue;
			}
			return self::is_agent( $lines[ $j ] );
		}
		return false;
	}

	/**
	 * Hat die Gruppe (ab Index) schon eine Content-Signal-Zeile?
	 *
	 * @param string[] $lines Zeilen.
	 * @param int      $from  Erste Regelzeile.
	 */
	private static function group_has_signal( array $lines, int $from ): bool {
		$count = count( $lines );
		for ( $j = $from; $j < $count; $j++ ) {
			if ( self::is_agent( $lines[ $j ] ) ) {
				return false;
			}
			if ( preg_match( '/^\s*content-signal\s*:/i', $lines[ $j ] ) ) {
				return true;
			}
		}
		return false;
	}
}
