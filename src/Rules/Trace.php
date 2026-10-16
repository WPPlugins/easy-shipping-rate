<?php

namespace EasyShippingRate\Rules;

/**
 * Keeps how each rule was read, for the report an administrator can switch on.
 * It holds nothing at all the rest of the time, so a customer's checkout never
 * pays for it.
 */
final class Trace {

	private $wanted;
	private $rules = array();
	private $notes = array();

	/**
	 * @param bool $wanted Whether an administrator asked for the report.
	 */
	public function __construct( $wanted ) {
		$this->wanted = (bool) $wanted;
	}

	/**
	 * Callers ask before building a line, since writing one costs more than
	 * throwing it away.
	 *
	 * @return bool
	 */
	public function is_wanted() {
		return $this->wanted;
	}

	/**
	 * @param array $rule How one rule was read.
	 */
	public function add_rule( array $rule ) {
		if ( $this->wanted ) {
			$this->rules[] = $rule;
		}
	}

	/**
	 * @param string $note Something worth saying about the whole calculation.
	 */
	public function add_note( $note ) {
		if ( $this->wanted ) {
			$this->notes[] = $note;
		}
	}

	/**
	 * @return array
	 */
	public function rules() {
		return $this->rules;
	}

	/**
	 * @return array
	 */
	public function notes() {
		return $this->notes;
	}
}
