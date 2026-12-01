<?php
/**
 * Copyright (c) Iurii Tkachenko. Licensed under OSL-3.0, see LICENSE.
 */
declare(strict_types=1);

namespace Normaro\Verifactu\Model\Provider;

/**
 * Customer of a document, provider-neutral.
 */
class CustomerData
{
    public const KIND_PERSON = 'person';
    public const KIND_COMPANY = 'company';

    /**
     * Value object; all fields are constructor arguments.
     *
     * @SuppressWarnings(PHPMD.ExcessiveParameterList)
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag) value object: the flag is data, not a code path
     *
     * @param string $kind person or company
     * @param string $firstName person first name, or the company name
     * @param string $lastName
     * @param string $country ISO 3166-1 alpha-2
     * @param string|null $taxId NIF / VAT number without spaces
     * @param string|null $street1
     * @param string|null $street2
     * @param string|null $city
     * @param string|null $postcode
     * @param string|null $region
     * @param string|null $email
     * @param string|null $contactId existing provider contact
     * @param bool $simplified sale without tax ID below the limit: needs a contact without a tax ID
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $firstName,
        public readonly string $lastName,
        public readonly string $country,
        public readonly ?string $taxId = null,
        public readonly ?string $street1 = null,
        public readonly ?string $street2 = null,
        public readonly ?string $city = null,
        public readonly ?string $postcode = null,
        public readonly ?string $region = null,
        public readonly ?string $email = null,
        public readonly ?string $contactId = null,
        public readonly bool $simplified = false
    ) {
    }

    /**
     * Customer of a simplified sale: the contact stored for sales with a tax ID is dropped, the email stays.
     *
     * @return self
     */
    public function asSimplified(): self
    {
        return $this->copy(null, true);
    }

    /**
     * The same customer with this provider contact.
     *
     * @param string $contactId
     * @return self
     */
    public function withContact(string $contactId): self
    {
        return $this->copy($contactId, $this->simplified);
    }

    /**
     * Copy with another contact and simplified mark.
     *
     * @param string|null $contactId
     * @param bool $simplified
     * @return self
     */
    private function copy(?string $contactId, bool $simplified): self
    {
        return new self(
            $this->kind,
            $this->firstName,
            $this->lastName,
            $this->country,
            $this->taxId,
            $this->street1,
            $this->street2,
            $this->city,
            $this->postcode,
            $this->region,
            $this->email,
            $contactId,
            $simplified
        );
    }
}
