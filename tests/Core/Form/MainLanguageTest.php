<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\Core\Form;

use eZ\Publish\API\Repository\LanguageService;
use eZ\Publish\API\Repository\Values\Content\Language as LanguageValue;
use eZ\Publish\Core\MVC\ConfigResolverInterface;
use Netgen\TagsBundle\API\Repository\Values\Tags\Tag;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\ExtraLanguages;
use Netgen\TagsBundle\Form\Type\TranslationListType;
use Netgen\TagsBundle\Tests\Core\Persistence\Legacy\Content\LanguageHandlerMock;
use Netgen\TagsBundle\Tests\Core\Persistence\Legacy\Tags\ExtraLanguagesFactory;
use Netgen\TagsBundle\Validator\Constraints\Language;
use Netgen\TagsBundle\Validator\LanguageValidator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\ConstraintValidatorFactoryInterface;
use Symfony\Component\Validator\Validation;

use function array_map;
use function array_values;
use function iterator_to_array;

/**
 * The administration offers and accepts only languages with a bit as the main one of a tag.
 */
final class MainLanguageTest extends TestCase
{
    private const ALL = ['gsw-CH', 'eng-GB', 'ger-DE'];

    public static function provideChoices(): iterable
    {
        yield 'new tag' => [true, false, ['eng-GB', 'ger-DE'], 'eng-GB'];

        yield 'translation of a tag' => [true, true, self::ALL, 'ger-DE'];

        yield 'new tag without such languages' => [false, false, self::ALL, 'gsw-CH'];

        yield 'new tag with a core that does not know them' => [null, false, self::ALL, 'gsw-CH'];
    }

    /**
     * @param string[] $choices
     *
     * @dataProvider provideChoices
     */
    public function testChoices(?bool $isEnabled, bool $hasTag, array $choices, string $selected): void
    {
        $languageService = $this->createMock(LanguageService::class);
        $languageService->method('loadLanguageListByCode')->with(self::ALL)->willReturn(array_map(
            static function (string $code): LanguageValue {
                return new LanguageValue(['languageCode' => $code, 'name' => 'Name ' . $code]);
            },
            self::ALL
        ));
        $configResolver = $this->createMock(ConfigResolverInterface::class);
        $configResolver->method('getParameter')->with('languages')->willReturn(self::ALL);

        $resolver = new OptionsResolver();
        (new TranslationListType($languageService, $configResolver, $this->createExtraLanguages($isEnabled)))->configureOptions($resolver);
        $options = $resolver->resolve(
            ['tag' => $hasTag ? new Tag(['mainLanguageCode' => 'ger-DE', 'languageCodes' => ['ger-DE', 'gsw-CH']]) : null]
        );

        self::assertSame($choices, array_values($options['choices']));
        self::assertSame($selected, $options['data']);
    }

    public static function provideMainLanguages(): iterable
    {
        yield 'with a bit' => ['eng-GB', true, []];

        yield 'without a bit' => ['gsw-CH', true, ['eztags.language.not_main_language']];

        yield 'switched off' => ['gsw-CH', false, []];

        yield 'a core that does not know them' => ['gsw-CH', null, []];
    }

    /**
     * @param string[] $messages
     *
     * @dataProvider provideMainLanguages
     */
    public function testValidator(string $languageCode, ?bool $isEnabled, array $messages): void
    {
        $languageValidator = new LanguageValidator($this->createMock(LanguageService::class), $this->createExtraLanguages($isEnabled));
        $factory = $this->createMock(ConstraintValidatorFactoryInterface::class);
        $factory->method('getInstance')->willReturn($languageValidator);
        $validator = Validation::createValidatorBuilder()
            ->setConstraintValidatorFactory($factory)
            ->getValidator();

        self::assertSame($messages, array_map(
            static function ($violation): string {
                return $violation->getMessageTemplate();
            },
            iterator_to_array($validator->validate($languageCode, new Language()))
        ));
    }

    private function createExtraLanguages(?bool $isEnabled): ExtraLanguages
    {
        $languageHandler = (new LanguageHandlerMock(ExtraLanguagesFactory::LANGUAGES))($this);

        return $isEnabled === null
            ? new ExtraLanguages($languageHandler)
            : ExtraLanguagesFactory::create($languageHandler, $isEnabled);
    }
}
