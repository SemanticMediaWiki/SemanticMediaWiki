<?php

/**
 * Namespace names and aliases
 *
 * A name that changes, through a new translation or a new fallback language,
 * stays as an alias of its language permanently, so existing links keep working.
 *
 * @file
 * @ingroup Extensions
 * @ingroup SMWLanguage
 */

// A localisation cache shared by a wiki farm is also built on wikis where
// Semantic MediaWiki is not enabled, and there extension.json defines nothing.
if ( !defined( 'SMW_NS_PROPERTY' ) ) {
	define( 'SMW_NS_PROPERTY', 102 );
}
if ( !defined( 'SMW_NS_PROPERTY_TALK' ) ) {
	define( 'SMW_NS_PROPERTY_TALK', 103 );
}
if ( !defined( 'SMW_NS_CONCEPT' ) ) {
	define( 'SMW_NS_CONCEPT', 108 );
}
if ( !defined( 'SMW_NS_CONCEPT_TALK' ) ) {
	define( 'SMW_NS_CONCEPT_TALK', 109 );
}
if ( !defined( 'SMW_NS_SCHEMA' ) ) {
	define( 'SMW_NS_SCHEMA', 112 );
}
if ( !defined( 'SMW_NS_SCHEMA_TALK' ) ) {
	define( 'SMW_NS_SCHEMA_TALK', 113 );
}

$namespaceNames = [];

$namespaceAliases = [];

/** Arabic (العربية) */
$namespaceNames['ar'] = [
	SMW_NS_PROPERTY => 'خاصية',
	SMW_NS_PROPERTY_TALK => 'نقاش_الخاصية',
	SMW_NS_CONCEPT => 'مبدأ',
	SMW_NS_CONCEPT_TALK => 'نقاش_المبدأ',
];

/** Egyptian Arabic (مصرى) */
$namespaceNames['arz'] = [
	SMW_NS_PROPERTY => 'خاصية',
	SMW_NS_PROPERTY_TALK => 'نقاش_الخاصية',
	SMW_NS_CONCEPT => 'مبدأ',
	SMW_NS_CONCEPT_TALK => 'نقاش_المبدأ',
];

/** Catalan (català) */
$namespaceNames['ca'] = [
	SMW_NS_PROPERTY => 'Propietat',
	SMW_NS_PROPERTY_TALK => 'Propietat_Discussió',
	SMW_NS_CONCEPT => 'Concepte',
	SMW_NS_CONCEPT_TALK => 'Concepte_Discussió',
];

/** German (Deutsch) */
$namespaceNames['de'] = [
	SMW_NS_PROPERTY => 'Attribut',
	SMW_NS_PROPERTY_TALK => 'Attribut_Diskussion',
	SMW_NS_CONCEPT => 'Konzept',
	SMW_NS_CONCEPT_TALK => 'Konzept_Diskussion',
	SMW_NS_SCHEMA => 'SMW/Schema',
	SMW_NS_SCHEMA_TALK => 'SMW/Schema_Diskussion',
];

/** Spanish (español) */
$namespaceNames['es'] = [
	SMW_NS_PROPERTY => 'Propiedad',
	SMW_NS_PROPERTY_TALK => 'Propiedad_discusión',
	SMW_NS_CONCEPT => 'Concepto',
	SMW_NS_CONCEPT_TALK => 'Concepto_discusión',
];

$namespaceAliases['es'] = [
	'Atributo' => SMW_NS_PROPERTY,
	'Atributo_discusión' => SMW_NS_PROPERTY_TALK,
];

/** Finnish (suomi) */
$namespaceNames['fi'] = [
	SMW_NS_PROPERTY => 'Ominaisuus',
	SMW_NS_PROPERTY_TALK => 'Keskustelu_ominaisuudesta',
	SMW_NS_CONCEPT => 'Konsepti',
	SMW_NS_CONCEPT_TALK => 'Keskustelu_konseptista',
];

/** French (français) */
$namespaceNames['fr'] = [
	SMW_NS_PROPERTY => 'Attribut',
	SMW_NS_PROPERTY_TALK => 'Discussion_attribut',
	SMW_NS_CONCEPT => 'Concept',
	SMW_NS_CONCEPT_TALK => 'Discussion_concept',
];

/** Hebrew (עברית) */
$namespaceNames['he'] = [
	SMW_NS_PROPERTY => 'תכונה',
	SMW_NS_PROPERTY_TALK => 'שיחת_תכונה',
	SMW_NS_CONCEPT => 'רעיון',
	SMW_NS_CONCEPT_TALK => 'שיחת_רעיון',
];

/** Hungarian (magyar) */
$namespaceNames['hu'] = [
	SMW_NS_PROPERTY => 'Tulajdonság',
	SMW_NS_PROPERTY_TALK => 'Tulajdonságvita',
	SMW_NS_CONCEPT => 'Koncepció',
	SMW_NS_CONCEPT_TALK => 'Koncepcióvita',
];

/** Indonesian (Bahasa Indonesia) */
$namespaceNames['id'] = [
	SMW_NS_PROPERTY => 'Properti',
	SMW_NS_PROPERTY_TALK => 'Pembicaraan_Properti',
	SMW_NS_CONCEPT => 'Konsep',
	SMW_NS_CONCEPT_TALK => 'Pembicaraan_Konsep',
];

/** Italian (italiano) */
$namespaceNames['it'] = [
	SMW_NS_PROPERTY => 'Proprietà',
	SMW_NS_PROPERTY_TALK => 'Discussione proprietà',
	SMW_NS_CONCEPT => 'Concetto',
	SMW_NS_CONCEPT_TALK => 'Discussione concetto',
];

/** Korean (한국어) */
$namespaceNames['ko'] = [
	SMW_NS_PROPERTY => '속성',
	SMW_NS_PROPERTY_TALK => '속성토론',
	SMW_NS_CONCEPT => '개념',
	SMW_NS_CONCEPT_TALK => '개념토론',
	SMW_NS_SCHEMA => 'smw/스키마',
	SMW_NS_SCHEMA_TALK => 'smw/스키마토론',
];

/** Norwegian Bokmål (norsk bokmål) */
$namespaceNames['nb'] = [
	SMW_NS_PROPERTY => 'Egenskap',
	SMW_NS_PROPERTY_TALK => 'Egenskap-diskusjon',
	SMW_NS_CONCEPT => 'Konsept',
	SMW_NS_CONCEPT_TALK => 'Konsept-diskusjon',
];

/** Dutch (Nederlands) */
$namespaceNames['nl'] = [
	SMW_NS_PROPERTY => 'Eigenschap',
	SMW_NS_PROPERTY_TALK => 'Overleg_eigenschap',
	SMW_NS_CONCEPT => 'Concept',
	SMW_NS_CONCEPT_TALK => 'Overleg_concept',
];

/** Polish (polski) */
$namespaceNames['pl'] = [
	SMW_NS_PROPERTY => 'Atrybut',
	SMW_NS_PROPERTY_TALK => 'Dyskusja_atrybutu',
	SMW_NS_CONCEPT => 'Pojęcie',
	SMW_NS_CONCEPT_TALK => 'Dyskusja_pojęcia',
	SMW_NS_SCHEMA => 'Semantyczny_Schemat',
	SMW_NS_SCHEMA_TALK => 'Dyskusja_semantycznego_schematu',
];

/** Portuguese (português) */
$namespaceNames['pt'] = [
	SMW_NS_PROPERTY => 'Propriedade',
	SMW_NS_PROPERTY_TALK => 'Discussão_propriedade',
	SMW_NS_CONCEPT => 'Conceito',
	SMW_NS_CONCEPT_TALK => 'Discussão_conceito',
];

/** Brazilian Portuguese (português do Brasil) */
$namespaceNames['pt-br'] = [
	SMW_NS_PROPERTY => 'Propriedade',
	SMW_NS_PROPERTY_TALK => 'Propriedade_Discussão',
	SMW_NS_CONCEPT => 'Conceito',
	SMW_NS_CONCEPT_TALK => 'Conceito_Discussão',
];

/** Russian (русский) */
$namespaceNames['ru'] = [
	SMW_NS_PROPERTY => 'Свойство',
	SMW_NS_PROPERTY_TALK => 'Обсуждение_свойства',
	SMW_NS_CONCEPT => 'Концепция',
	SMW_NS_CONCEPT_TALK => 'Обсуждение_концепции',
];

/** Slovak (slovenčina) */
$namespaceNames['sk'] = [
	SMW_NS_PROPERTY => 'Atribút',
	SMW_NS_PROPERTY_TALK => 'Diskusia o atribúte',
	SMW_NS_CONCEPT => 'Concept',
	SMW_NS_CONCEPT_TALK => 'Concept_talk',
];

/** Ukrainian (українська) */
$namespaceNames['uk'] = [
	SMW_NS_PROPERTY => 'Властивість',
	SMW_NS_PROPERTY_TALK => 'Обговорення_властивості',
	SMW_NS_CONCEPT => 'Концепція',
	SMW_NS_CONCEPT_TALK => 'Обговорення_концепції',
	SMW_NS_SCHEMA => 'smw/schema',
	SMW_NS_SCHEMA_TALK => 'smw/schema_talk',
];

/** Chinese (China) (中文（中国大陆）) */
$namespaceNames['zh-cn'] = [
	SMW_NS_PROPERTY => '属性',
	SMW_NS_PROPERTY_TALK => '属性讨论',
	SMW_NS_CONCEPT => '概念',
	SMW_NS_CONCEPT_TALK => '概念讨论',
	SMW_NS_SCHEMA => 'SMW/模式',
	SMW_NS_SCHEMA_TALK => 'SMW/模式讨论',
];

/** Traditional Chinese (中文（繁體）) */
$namespaceAliases['zh-hant'] = [
	'属性' => SMW_NS_PROPERTY,
	'属性讨论' => SMW_NS_PROPERTY_TALK,
	'概念讨论' => SMW_NS_CONCEPT_TALK,
	'SMW/模式' => SMW_NS_SCHEMA,
	'SMW/模式讨论' => SMW_NS_SCHEMA_TALK,
];

/** Chinese (Taiwan) (中文（臺灣）) */
$namespaceNames['zh-tw'] = [
	SMW_NS_PROPERTY => '屬性',
	SMW_NS_PROPERTY_TALK => '屬性討論',
	SMW_NS_CONCEPT => '概念',
	SMW_NS_CONCEPT_TALK => '概念討論',
];
