<?php

namespace SMW\Tests\Integration\Localizer;

use SMW\Localizer\Localizer;
use SMW\Tests\SMWIntegrationTestCase;

/**
 * Pages hold dates with these names, so a name that MediaWiki stops using goes
 * into SMW's language file.
 *
 * @covers \SMW\Localizer\LocalLanguage\LocalLanguage
 * @covers \SMW\Localizer\Localizer
 * @group semantic-mediawiki
 * @group Database
 *
 * @license GPL-2.0-or-later
 */
class LocalizerMonthNamesTest extends SMWIntegrationTestCase {

	/**
	 * @dataProvider monthNamesProvider
	 *
	 * @param string $languageCode
	 * @param string[] $namesByMonth separated by spaces, from January
	 */
	public function testReadsTheMonthNamesOfTheLanguage( string $languageCode, array $namesByMonth ): void {
		$this->assertSame( $this->numberNames( $namesByMonth ), $this->readNames( $languageCode, $namesByMonth ) );
	}

	/**
	 * @return array<string,int>
	 */
	private function numberNames( array $namesByMonth ): array {
		$numbers = [];

		foreach ( $namesByMonth as $index => $names ) {
			$numbers += array_fill_keys( explode( ' ', $names ), $index + 1 );
		}

		return $numbers;
	}

	/**
	 * @return array<string,int|false>
	 */
	private function readNames( string $languageCode, array $namesByMonth ): array {
		$names = explode( ' ', implode( ' ', $namesByMonth ) );

		return array_combine( $names, array_map( fn ( string $name ) => $this->readName( $languageCode, $name ), $names ) );
	}

	private function readName( string $languageCode, string $name ): int|false {
		return Localizer::getInstance()->getMonthNames( $languageCode )->findMonthNumber( $name );
	}

	public static function monthNamesProvider(): iterable {
		yield 'ar' => [ 'ar', [
			'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو',
			'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر',
		] ];
		yield 'arz' => [ 'arz', [
			'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو',
			'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر',
		] ];
		yield 'ca' => [ 'ca', [
			'gener gen', 'febrer febr', 'març', 'abril abr', 'maig', 'juny',
			'juliol jul', 'agost ag', 'setembre set', 'octubre oct', 'novembre nov', 'desembre des',
		] ];
		yield 'de' => [ 'de', [
			'januar jan', 'februar feb', 'märz mär', 'april apr', 'mai', 'juni jun',
			'juli jul', 'august aug', 'september sep', 'oktober okt', 'november nov', 'dezember dez',
		] ];
		yield 'es' => [ 'es', [
			'enero ene', 'febrero feb', 'marzo mar', 'abril abr', 'mayo may', 'junio jun',
			'julio jul', 'agosto ago', 'septiembre sep', 'octubre oct', 'noviembre nov', 'diciembre dic',
		] ];
		yield 'fi' => [ 'fi', [
			'tammikuu', 'helmikuu', 'maaliskuu', 'huhtikuu', 'toukokuu', 'kesäkuu',
			'heinäkuu', 'elokuu', 'syyskuu', 'lokakuu', 'marraskuu', 'joulukuu',
		] ];
		yield 'fr' => [ 'fr', [
			'janvier jan', 'février fév', 'mars mar', 'avril avr', 'mai', 'juin jun',
			'juillet jul', 'août aoû', 'septembre sep', 'octobre oct', 'novembre nov', 'décembre déc',
		] ];
		yield 'he' => [ 'he', [
			'ינואר', 'פברואר', 'מרץ', 'אפריל', 'מאי', 'יוני',
			'יולי', 'אוגוסט', 'ספטמבר', 'אוקטובר', 'נובמבר', 'דצמבר',
		] ];
		yield 'hu' => [ 'hu', [
			'január jan', 'február feb', 'március már', 'április ápr', 'május máj', 'június jún',
			'július júl', 'augusztus aug', 'szeptember sze', 'október okt', 'november nov', 'december dec',
		] ];
		yield 'id' => [ 'id', [
			'januari jan', 'februari feb', 'maret mar', 'april apr', 'mei', 'juni jun',
			'juli jul', 'agustus agu', 'september sep', 'oktober okt', 'november nov', 'desember des',
		] ];
		yield 'it' => [ 'it', [
			'gennaio gen', 'febbraio feb', 'marzo mar', 'aprile apr', 'maggio mag', 'giugno giu',
			'luglio lug', 'agosto ago', 'settembre set', 'ottobre ott', 'novembre nov', 'dicembre dic',
		] ];
		yield 'nb' => [ 'nb', [
			'januar jan', 'februar feb', 'mars', 'april', 'mai', 'juni',
			'juli', 'august aug', 'september sep', 'oktober okt', 'november nov', 'desember des',
		] ];
		yield 'nl' => [ 'nl', [
			'januari jan', 'februari feb', 'maart mar', 'april apr', 'mei', 'juni jun',
			'juli jul', 'augustus aug', 'september sep', 'oktober okt', 'november nov', 'december dec',
		] ];
		yield 'pl' => [ 'pl', [
			'styczeń sty stycznia', 'luty lut lutego', 'marzec mar marca', 'kwiecień kwi kwietnia', 'maj maja', 'czerwiec cze czerwca',
			'lipiec lip lipca', 'sierpień sie sierpnia', 'wrzesień wrz września', 'październik paź października', 'listopad lis listopada', 'grudzień gru grudnia',
		] ];
		yield 'pt-br' => [ 'pt-br', [
			'janeiro jan', 'fevereiro fev', 'março mar', 'abril abr', 'maio mai', 'junho jun',
			'julho jul', 'agosto ago', 'setembro set', 'outubro out', 'novembro nov', 'dezembro dez',
		] ];
		yield 'pt' => [ 'pt', [
			'janeiro jan', 'fevereiro fev', 'março mar', 'abril abr', 'maio mai', 'junho jun',
			'julho jul', 'agosto ago', 'setembro set', 'outubro out', 'novembro nov', 'dezembro dez',
		] ];
		yield 'ru' => [ 'ru', [
			'января янв', 'февраля фев', 'марта мар', 'апреля апр', 'мая', 'июня июн',
			'июля июл', 'августа авг', 'сентября сен', 'октября окт', 'ноября ноя', 'декабря дек',
		] ];
		yield 'uk' => [ 'uk', [
			'січня січ', 'лютого лют', 'березня бер', 'квітня кві', 'травня тра', 'червня чер',
			'липня лип', 'серпня сер', 'вересня вер', 'жовтня жов', 'листопада лист', 'грудня гру',
		] ];
	}

	/**
	 * @dataProvider fallbackProvider
	 */
	public function testReadsTheMonthNamesOfTheLanguageItFallsBackTo( string $languageCode, string $name, int $number ): void {
		$this->assertSame( $number, $this->readName( $languageCode, $name ) );
	}

	public static function fallbackProvider(): iterable {
		yield 'Kashubian reads the Polish abbreviation' => [ 'csb', 'lip', 7 ];
		yield 'Lower Sorbian reads German' => [ 'dsb', 'März', 3 ];
		yield 'Bashkir reads Russian' => [ 'ba', 'февраля', 2 ];
		yield 'Northern Sami reads Norwegian' => [ 'se', 'desember', 12 ];
		yield 'Haitian reads the French name only SMW has' => [ 'ht', 'aoû', 8 ];
	}

}
