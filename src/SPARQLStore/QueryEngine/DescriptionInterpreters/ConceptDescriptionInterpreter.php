<?php

namespace SMW\SPARQLStore\QueryEngine\DescriptionInterpreters;

use SMW\DataItems\Property;
use SMW\DataItems\WikiPage;
use SMW\Export\Exporter;
use SMW\Query\Language\ConceptDescription;
use SMW\Query\Language\Conjunction;
use SMW\Query\Language\Description;
use SMW\Query\Language\Disjunction;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\SPARQLStore\QueryEngine\Condition\FalseCondition;
use SMW\SPARQLStore\QueryEngine\ConditionBuilder;
use SMW\SPARQLStore\QueryEngine\DescriptionInterpreter;
use SMW\Utils\ConceptExpansionGuard;
use UnexpectedValueException;

/**
 * @license GPL-2.0-or-later
 * @since 2.1
 *
 * @author Markus Krötzsch
 * @author mwjames
 */
class ConceptDescriptionInterpreter implements DescriptionInterpreter {

	private Exporter $exporter;

	/**
	 * @since 2.1
	 */
	public function __construct(
		private readonly ConditionBuilder $conditionBuilder,
		private readonly ConceptExpansionGuard $expansionGuard,
	) {
		$this->exporter = Exporter::getInstance();
	}

	/**
	 * @since 2.2
	 *
	 * {@inheritDoc}
	 */
	public function canInterpretDescription( Description $description ): bool {
		return $description instanceof ConceptDescription;
	}

	/**
	 * @since 2.2
	 *
	 * {@inheritDoc}
	 */
	public function interpretDescription( Description $description ) {
		if ( !$description instanceof ConceptDescription ) {
			throw new UnexpectedValueException( 'Expected ConceptDescription' );
		}

		// Bound the total concept expansion for this query build. The circular
		// reference guard below only blocks a true cycle; an acyclic fan-out
		// (shared sub-concepts reached by several disjuncts) is otherwise
		// re-expanded once per path and grows without limit.
		if ( !$this->expansionGuard->acquire() ) {
			$this->conditionBuilder->addError(
				[ 'smw-query-condition-circular', $description->getQueryString() ]
			);

			return new FalseCondition();
		}

		try {
			$joinVariable = $this->conditionBuilder->getJoinVariable();
			$orderByProperty = $this->conditionBuilder->getOrderByProperty();

			$conceptDescription = $this->getConceptDescription(
				$description->getConcept()
			);

			if ( $conceptDescription === '' ) {
				return new FalseCondition();
			}

			$hash = 'concept-' . $conceptDescription->getQueryString();

			$this->conditionBuilder->getCircularReferenceGuard()->mark( $hash );

			if ( $this->conditionBuilder->getCircularReferenceGuard()->isCircular( $hash ) ) {

				$this->conditionBuilder->addError(
					[ 'smw-query-condition-circular', $description->getQueryString() ]
				);

				return new FalseCondition();
			}

			$this->conditionBuilder->setJoinVariable( $joinVariable );
			$this->conditionBuilder->setOrderByProperty( $orderByProperty );

			$condition = $this->conditionBuilder->mapDescriptionToCondition(
				$conceptDescription
			);

			$this->conditionBuilder->getCircularReferenceGuard()->unmark( $hash );

			return $condition;
		} finally {
			$this->expansionGuard->release();
		}
	}

	private function getConceptDescription( WikiPage $concept ) {
		$applicationFactory = ApplicationFactory::getInstance();

		$value = $applicationFactory->getStore()->getSemanticData( $concept )->getPropertyValues(
			new Property( '_CONC' )
		);

		if ( $value === null || $value === [] ) {
			return '';
		}

		$value = end( $value );

		$description = $applicationFactory->getQueryFactory()->newQueryParser()->getQueryDescription(
			$value->getConceptQuery()
		);

		$this->findCircularDescription( $concept, $description );

		return $description;
	}

	private function findCircularDescription( $concept, $description ): void {
		if ( $description instanceof ConceptDescription ) {
			if ( $description->getConcept()->equals( $concept ) ) {
				$this->conditionBuilder->addError(
					[ 'smw-query-condition-circular', $description->getQueryString() ]
				);
				return;
			}
		}

		if ( $description instanceof Conjunction || $description instanceof Disjunction ) {
			foreach ( $description->getDescriptions() as $desc ) {
				$this->findCircularDescription( $concept, $desc );
			}
		}
	}

}
