<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Validator\Constraints;

use Symfony\Component\Validator\Constraint;

/**
 * The main language of a tag.
 */
final class Language extends Constraint
{
    public string $message = 'netgen_tags.language.no_language';

    public string $notMainMessage = 'netgen_tags.language.not_main_language';

    public function validatedBy(): string
    {
        return 'netgen_tags_language';
    }
}
