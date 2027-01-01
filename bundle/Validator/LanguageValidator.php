<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Validator;

use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\LanguageService;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\ExtraLanguages;
use Netgen\TagsBundle\Validator\Constraints\Language;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class LanguageValidator extends ConstraintValidator
{
    private LanguageService $languageService;

    private ?ExtraLanguages $extraLanguages;

    public function __construct(LanguageService $languageService, ?ExtraLanguages $extraLanguages = null)
    {
        $this->languageService = $languageService;
        $this->extraLanguages = $extraLanguages;
    }

    /**
     * @param mixed $value
     */
    public function validate($value, Constraint $constraint): void
    {
        if ($value === null) {
            return;
        }

        if (!$constraint instanceof Language) {
            throw new UnexpectedTypeException(
                $constraint,
                Language::class,
            );
        }

        try {
            $this->languageService->loadLanguage($value);
        } catch (NotFoundException $exception) {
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
