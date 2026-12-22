<?php
/** Finds money amounts in text and compares them with the verified prices of the business profile. */
namespace SEOContentEngine\Content;

defined( 'ABSPATH' ) || exit;
final class Prices {
	private const NUMBER     = '(?:\d{1,3}(?:[\h.,\x{2019}\x27]\d{3})+(?!\d)(?:[.,]\d{1,2}(?!\d))?|\d+(?:[.,]\d+)?)';
	private const MULTIPLIER = '(?:(?:тыс|т|млн)\.|(?:тысяч\p{L}*|тыс|т|миллион\p{L}*|млн|thousand|million|mln|k|к|m)(?!\p{L}))';
	private const CURRENCY   = '(?:[$€£₸₽₴]|(?:USD|EUR|GBP|KZT|RUB|UAH|тенге|тг|рубл(?:ь|я|ю|е|ей|ям|ями|ях|ем|ём)|руб|р|доллар\p{L}*|евро|dollars?|euros?|tenge|rubles?)(?!\p{L}))';
	private const RANGE      = '\h*(?:-|–|—|до|to)\h*';
	private const CODES      = array(
		'$'      => 'USD',
		'usd'    => 'USD',
		'доллар' => 'USD',
		'dollar' => 'USD',
		'€'      => 'EUR',
		'eur'    => 'EUR',
		'евро'   => 'EUR',
		'£'      => 'GBP',
		'gbp'    => 'GBP',
		'₸'      => 'KZT',
		'kzt'    => 'KZT',
		'тенге'  => 'KZT',
		'тг'     => 'KZT',
		'tenge'  => 'KZT',
		'₴'      => 'UAH',
		'uah'    => 'UAH',
		'₽'      => 'RUB',
		'rub'    => 'RUB',
		'руб'    => 'RUB',
		'р'      => 'RUB',
	);
	/** Each item: text as written, amount as a plain number, ISO currency. A range gives two items. */
	public static function find( string $text ): array {
		$n       = self::NUMBER;
		$m       = self::MULTIPLIER;
		$c       = self::CURRENCY;
		$r       = self::RANGE;
		$pattern = "/(?<![\\p{L}\\d])(?:(?<c1>$c)\\h*(?<a1>$n)(?:\\h*(?<m1>$m))?(?:$r(?:$c\\h*)?(?<b1>$n)(?:\\h*(?<n1>$m))?)?|(?:(?<a2>$n)(?:\\h*(?<m2>$m))?$r)?(?<b2>$n)(?:\\h*(?<n2>$m))?\\h*(?<c2>$c))/iu";
		preg_match_all( $pattern, $text, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL );
		$found = array();
		foreach ( $matches as $match ) {
			$prefixed = null !== $match['c1'];
			$currency = self::currency( (string) ( $prefixed ? $match['c1'] : $match['c2'] ) );
			$low      = $prefixed ? $match['a1'] : $match['a2'];
			$low_m    = $prefixed ? $match['m1'] : $match['m2'];
			$high     = $prefixed ? $match['b1'] : $match['b2'];
			$high_m   = $prefixed ? $match['n1'] : $match['n2'];
			if ( null !== $low ) {
				// "100–150 тыс." means both ends are in thousands.
				$amount  = self::amount( $low, $low_m ?? ( null !== $high && self::amount( $low, null ) < 1000 ? $high_m : null ) );
				$found[] = array(
					'text'     => trim( $match[0] ),
					'amount'   => $amount,
					'currency' => $currency,
				);
			}
			if ( null !== $high ) {
				$found[] = array(
					'text'     => trim( $match[0] ),
					'amount'   => self::amount( $high, $high_m ),
					'currency' => $currency,
				);
			}
		}
		return $found;
	}
	/** Price strings from the text which the profile does not confirm. */
	public static function unverified( string $text, string $verified ): array {
		$prices = self::find( $verified );
		// Amounts written without a currency ("Landing page: 150000") confirm the number in any currency.
		preg_match_all( '/(?<!\d)' . self::NUMBER . '(?:\h*' . self::MULTIPLIER . ')?/iu', str_replace( array_column( $prices, 'text' ), ' | ', $verified ), $bare );
		$plain = array();
		foreach ( $bare[0] as $item ) {
			preg_match( '/^(' . self::NUMBER . ')\h*(.*)$/iu', $item, $parts );
			$plain[] = self::amount( $parts[1], $parts[2] ?: null );
		}
		$unknown = array();
		foreach ( self::find( $text ) as $price ) {
			$ok = in_array( $price['amount'], $plain, true );
			foreach ( $prices as $known ) {
				$ok = $ok || ( $known['amount'] === $price['amount'] && $known['currency'] === $price['currency'] ); }
			if ( ! $ok ) {
				$unknown[] = $price['text']; }
		}
		return array_values( array_unique( $unknown ) );
	}
	private static function amount( string $number, ?string $multiplier ): float {
		$number = preg_replace( '/[\h.,\x{2019}\x27](?=\d{3}(?!\d))/u', '', $number );
		$value  = (float) str_replace( ',', '.', $number );
		$unit   = mb_strtolower( (string) $multiplier );
		if ( preg_match( '/^(?:т|k|к|thousand)/u', $unit ) ) {
			$value *= 1000;
		} elseif ( preg_match( '/^м|^m/u', $unit ) ) {
			$value *= 1000000; }
		return round( $value, 2 );
	}
	private static function currency( string $raw ): string {
		$raw = mb_strtolower( $raw );
		foreach ( self::CODES as $start => $code ) {
			if ( str_starts_with( $raw, $start ) ) {
				return $code; }
		}
		return $raw;
	}
}
