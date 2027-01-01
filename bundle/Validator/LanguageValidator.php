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
    public function __construct(
        private LanguageService $languageService,
        private ?ExtraLanguages $extraLanguages = null,
    ) {}

    public function validate(mixed $value, Constraint $constraint): void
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
        } catch (NotFoundException) {
            $this->context->buildViolation($constraint->message)
                ->setParameter('%languageCode%', $value)
                ->addViolation();

            return;
        }

        if ($this->extraLanguages?->isExtra($value) === true) {
            $this->context->buildViolation($constraint->notMainMessage)
                ->setParameter('%languageCode%', $value)
                ->addViolation();
        }
    }
}
