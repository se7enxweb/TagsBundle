<?php

namespace Netgen\TagsBundle\Validator;

use eZ\Publish\API\Repository\Exceptions\NotFoundException;
use eZ\Publish\API\Repository\LanguageService;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\ExtraLanguages;
use Netgen\TagsBundle\Validator\Constraints\Language;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

class LanguageValidator extends ConstraintValidator
{
    /**
     * @var \eZ\Publish\API\Repository\LanguageService
     */
    protected $languageService;

    /**
     * @var \Netgen\TagsBundle\Core\Persistence\Legacy\Tags\ExtraLanguages|null
     */
    private $extraLanguages;

    /**
     * LanguageValidator constructor.
     *
     * @param \eZ\Publish\API\Repository\LanguageService $languageService
     * @param \Netgen\TagsBundle\Core\Persistence\Legacy\Tags\ExtraLanguages|null $extraLanguages
     */
    public function __construct(
        LanguageService $languageService,
        ExtraLanguages $extraLanguages = null
    ) {
        $this->extraLanguages = $extraLanguages;
        $this->languageService = $languageService;
    }

    /**
     * Checks if the passed value is valid.
     *
     * @param mixed $value The value that should be validated
     * @param \Symfony\Component\Validator\Constraint $constraint The constraint for the validation
     *
     * @throws \Symfony\Component\Validator\Exception\UnexpectedTypeException If the type is unexpected
     */
    public function validate($value, Constraint $constraint)
    {
        if ($value === null) {
            return;
        }

        if (!$constraint instanceof Language) {
            throw new UnexpectedTypeException(
                $constraint,
                Language::class
            );
        }

        try {
            $this->languageService->loadLanguage($value);
        } catch (NotFoundException $e) {
            $this->context->buildViolation($constraint->message)
                ->setParameter('%languageCode%', $value)
                ->addViolation();

            return;
        }

        if ($this->extraLanguages !== null && $this->extraLanguages->isExtra($value)) {
            $this->context->buildViolation($constraint->notMainMessage)
                ->setParameter('%languageCode%', $value)
                ->addViolation();
        }
    }
}
