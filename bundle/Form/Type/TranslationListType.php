<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Form\Type;

use eZ\Publish\API\Repository\LanguageService;
use eZ\Publish\Core\MVC\ConfigResolverInterface;
use Generator;
use Netgen\TagsBundle\API\Repository\Values\Tags\Tag;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\ExtraLanguages;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

use function array_filter;
use function array_values;
use function in_array;
use function iterator_to_array;

final class TranslationListType extends AbstractType
{
    /**
     * @var \eZ\Publish\API\Repository\LanguageService
     */
    private $languageService;

    /**
     * @var \eZ\Publish\Core\MVC\ConfigResolverInterface
     */
    private $configResolver;

    /**
     * @var \Netgen\TagsBundle\Core\Persistence\Legacy\Tags\ExtraLanguages|null
     */
    private $extraLanguages;

    public function __construct(
        LanguageService $languageService,
        ConfigResolverInterface $configResolver,
        ?ExtraLanguages $extraLanguages = null
    ) {
        $this->extraLanguages = $extraLanguages;
        $this->languageService = $languageService;
        $this->configResolver = $configResolver;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);

        $languages = $this->configResolver->getParameter('languages');

        $choices = iterator_to_array(
            (function () use ($languages): Generator {
                foreach ($this->languageService->loadLanguageListByCode($languages) as $language) {
                    yield $language->name => $language->languageCode;
                }
            })()
        );

        // The main language of a new tag always has a bit
        $mainChoices = array_filter(
            $choices,
            function (string $languageCode): bool {
                return $this->extraLanguages === null || !$this->extraLanguages->isExtra($languageCode);
            }
        );

        $resolver
            ->setRequired('tag')
            ->setAllowedTypes('tag', [Tag::class, 'null'])
            ->setDefaults(
                [
                    'tag' => null,
                    'choices' => static function (Options $options) use ($choices, $mainChoices): array {
                        return $options['tag'] instanceof Tag ? $choices : $mainChoices;
                    },
                    'expanded' => true,
                    'multiple' => false,
                    'label' => false,
                    'data' => static function (Options $options) use ($languages, $mainChoices): ?string {
                        if ($options['tag'] instanceof Tag) {
                            return $options['tag']->mainLanguageCode;
                        }

                        return in_array($languages[0] ?? null, $mainChoices, true) ? $languages[0] : (array_values($mainChoices)[0] ?? null);
                    },
                    'preferred_choices' => static function (Options $options): array {
                        if ($options['tag'] instanceof Tag) {
                            return $options['tag']->languageCodes;
                        }

                        return [];
                    },
                ]
            );
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars += [
            'tag' => $options['tag'],
        ];
    }

    public function getParent(): string
    {
        return ChoiceType::class;
    }
}
