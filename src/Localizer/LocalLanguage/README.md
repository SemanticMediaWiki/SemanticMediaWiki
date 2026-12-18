It provides the language data Semantic MediaWiki keeps in its own JSON files, such as the names of built-in datatypes and properties.

## JSON format

The location of the content files is determined by the [`$smwgExtraneousLanguageFileDir`](https://www.semantic-mediawiki.org/wiki/Help:$smwgExtraneousLanguageFileDir) setting.

A language falls back along MediaWiki's fallback chain for it, which ends with English. Datatype and property
labels and aliases fall back one entry at a time; every other field comes whole from the first language in the chain
that has it.

### Field definitions

- `datatype`
  - `labels` datatype labels
  - `aliases` datatype aliases
- `property`
  - `labels` predefined property labels
  - `aliases` predefined property aliases
- `date`
  - `format` to define a rule set of how to resolve preferred date formats for dates with 1, 2, and 3 components. It is defined as an array where the constants define the order of the interpretation.
    - `SMW_MDY` Month-Day-Year
    - `SMW_DMY` Day-Month-Year
    - `SMW_YMD` Year-Month-Day
    - `SMW_YDM` Year-Day-Month
    - `SMW_MY` Month-Year
    - `SMW_YM` Year-Month
    - `SMW_Y` Year
    - `SMW_YEAR` an entered digit can be a year
    - `SMW_DAY` an entered digit can be a day
    - `SMW_MONTH` an entered digit can be a month
    - `SMW_DAY_MONTH_YEAR` an entered digit can be a day, month or year
    - `SMW_DAY_YEAR` an entered digit can be either a day or a year
  - `precision` used to define the rules of formatting for a specific precision:
    - `SMW_PREC_Y` Year
    - `SMW_PREC_YMD` Year, Month, and Day
    - `SMW_PREC_YMDT` Year, Month, Day, and Time
    - `SMW_PREC_YMDTZ` Year, Month, Day, Time and Timezone
  - `months` twelve lists naming each month, accepted in dates besides MediaWiki's month names and taking precedence over them; date captions use the first name of each list when MediaWiki's names cannot be read back
- `@...` fields leading with `@` are identified as comment fields

### Changing labels

When a datatype or property label changes, the old label moves to that language's `aliases` in the same change. Aliases are never removed.

### Example

<pre>
{
	"datatype": {
		"labels":{
			"_wpg": "Page"
		},
		"aliases":{
			"Page": "_wpg"
		}
	},
	"property": {
		"labels":{
			"_TYPE": "Has type"
		},
		"aliases": {
			"Has type": "_TYPE"
		}
	},
	"date":{
		"precision": {
			"SMW_PREC_YMDTZ": "H:i:s T, j F Y"
		},
		"format": [
			[
				"SMW_Y"
			]
		],
		"months": [
			[
				"January",
				"Jan"
			]
		]
	}
}
</pre>

## Technical notes

<pre>
SMW\Localizer\LocalLanguage
├─ LocalLanguage 			# interface to the language functions
├─ JsonContentsFileReader	# access the contents of a `JSON` file
└─ FallbackFinder		# resolving the fallback chain
</pre>
