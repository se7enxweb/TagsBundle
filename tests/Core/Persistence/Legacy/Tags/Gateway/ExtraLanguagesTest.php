<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\Core\Persistence\Legacy\Tags\Gateway;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Ibexa\Contracts\Core\Repository\Exceptions\InvalidArgumentException;
use Ibexa\Core\Persistence\Legacy\Content\Language\MaskGenerator;
use Ibexa\Tests\Core\Persistence\Legacy\TestCase;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Gateway\DoctrineDatabase;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Handler;
use Netgen\TagsBundle\Core\Persistence\Legacy\Tags\Mapper;
use Netgen\TagsBundle\SPI\Persistence\Tags\CreateStruct;
use Netgen\TagsBundle\SPI\Persistence\Tags\SynonymCreateStruct;
use Netgen\TagsBundle\SPI\Persistence\Tags\Tag;
use Netgen\TagsBundle\SPI\Persistence\Tags\UpdateStruct;
use Netgen\TagsBundle\Tests\Core\Persistence\Legacy\Content\LanguageHandlerMock;
use Netgen\TagsBundle\Tests\Core\Persistence\Legacy\Tags\ExtraLanguagesFactory;

use function array_filter;
use function array_map;
use function array_values;
use function count;
use function file_get_contents;
use function implode;
use function is_array;
use function ksort;
use function preg_split;
use function str_contains;
use function trim;

/**
 * Tags in languages beyond the 62 with a bit, from the handler down to the rows.
 */
final class ExtraLanguagesTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../../../../_fixtures/';

    private const int GSW = 1000000001;

    private const int NDS = 1000000003;

    private Handler $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $connection = $this->getDatabaseConnection();
        self::createSchema($connection, $this->db);
        $this->insertDatabaseFixture(self::FIXTURES . 'tags_tree.php');
        self::insertRows($connection);
        if ($this->db === 'pgsql') {
            $connection->executeStatement("SELECT setval('eztags_id_seq', (SELECT MAX(id) FROM eztags))");
        }

        $this->handler = $this->createHandler($connection);
    }

    public function testLanguagesOfATag(): void
    {
        $tag = $this->handler->load(301);
        self::assertSame([2, 4, self::GSW, self::NDS], $tag->languageIds);
        self::assertKeywords(['eng-GB' => 'mountain', 'ger-DE' => 'Berg', 'gsw-CH' => 'Bärg', 'nds-DE' => 'Barg'], $tag);
        self::assertTrue($tag->alwaysAvailable);

        self::assertSame([2, 4, self::GSW, self::NDS], $this->handler->loadTagInfo(301)->languageIds);
        self::assertSame([2, 4, self::GSW, self::NDS], $this->handler->loadTagInfoByRemoteId('extra-301')->languageIds);
        self::assertSame([2, 4, self::GSW, self::NDS], $this->handler->loadByRemoteId('extra-301', ['eng-GB'])->languageIds);
        self::assertSame([2], $this->handler->loadTagInfo(16)->languageIds);
    }

    /**
     * An unpublished keyword does not count, and a code that is no language gives no id.
     */
    public function testWhatDoesNotCount(): void
    {
        $tag = $this->handler->load(302);
        self::assertSame([4, self::NDS], $tag->languageIds);
        self::assertKeywords(['ger-DE' => 'Dorf', 'nds-DE' => 'Dorp'], $tag);
        self::assertSame([], $this->handler->loadList([302], ['gsw-CH']));
        self::assertSame(0, $this->handler->getTagsByKeywordCount('Dörfli', 'gsw-CH'));

        self::assertSame([2], $this->handler->load(304)->languageIds);
        self::assertSame([2], $this->handler->loadTagInfo(304)->languageIds);
    }

    public function testFilterByLanguage(): void
    {
        self::assertKeywords(['gsw-CH' => 'Bärg'], $this->handler->load(301, ['gsw-CH'], false));
        self::assertKeywords(['eng-GB' => 'mountain', 'gsw-CH' => 'Bärg'], $this->handler->load(301, ['gsw-CH']));
        self::assertKeywords(['nds-DE' => 'Dorp'], $this->handler->load(302, ['nds-DE']));

        self::assertSame([301], self::getIds($this->handler->loadChildren(16, 0, -1, ['gsw-CH'], false)));
        self::assertSame(1, $this->handler->getChildrenCount(16, ['gsw-CH'], false));
        self::assertSame(2, $this->handler->getChildrenCount(16, ['nds-DE'], false));
        self::assertSame([303], self::getIds($this->handler->loadSynonyms(301, 0, -1, ['gsw-CH'], false)));
        self::assertSame(1, $this->handler->getSynonymCount(301, ['gsw-CH'], false));

        self::assertSame([301], self::getIds($this->handler->loadTagsByKeyword('Bärg', 'gsw-CH')));
        self::assertSame([], self::getIds($this->handler->loadTagsByKeyword('Bärg', 'ger-DE')));
        self::assertSame(301, $this->handler->loadTagByKeywordAndParentId('Bärg', 16, ['gsw-CH'])->id);
        self::assertSame(1, $this->handler->searchTags('Bär', 'gsw-CH')->totalCount);
    }

    public function testCreate(): void
    {
        $createStruct = new CreateStruct();
        $createStruct->parentTagId = 301;
        $createStruct->mainLanguageCode = 'ger-DE';
        $createStruct->keywords = ['gsw-CH' => 'Hüsli', 'ger-DE' => 'Haus'];
        $createStruct->remoteId = 'new-tag';
        $createStruct->alwaysAvailable = true;
        $tag = $this->handler->create($createStruct);

        self::assertSame([4, self::GSW], $tag->languageIds);
        self::assertSame('ger-DE', $tag->mainLanguageCode);
        self::assertSame([['Haus', 4, 5]], $this->fetchTag($tag->id));
        self::assertSame([['ger-DE', 5, 'Haus', 1], ['gsw-CH', 0, 'Hüsli', 1]], $this->fetchKeywords($tag->id));

        $synonymCreateStruct = new SynonymCreateStruct();
        $synonymCreateStruct->mainTagId = $tag->id;
        $synonymCreateStruct->mainLanguageCode = 'eng-GB';
        $synonymCreateStruct->keywords = ['eng-GB' => 'house', 'nds-DE' => 'Huus', 'gsw-CH' => 'Huus'];
        $synonymCreateStruct->remoteId = 'new-synonym';
        $synonymCreateStruct->alwaysAvailable = false;
        $synonym = $this->handler->addSynonym($synonymCreateStruct);

        self::assertSame([2, self::GSW, self::NDS], $synonym->languageIds);
        self::assertSame([['house', 2, 2]], $this->fetchTag($synonym->id));
        self::assertSame(
            [['eng-GB', 2, 'house', 1], ['gsw-CH', 0, 'Huus', 1], ['nds-DE', 0, 'Huus', 1]],
            $this->fetchKeywords($synonym->id),
        );
    }

    /**
     * The mask does not depend on whether the mask generator of the core knows these languages.
     */
    public function testLanguageMaskIsMadeOfLanguagesWithABit(): void
    {
        $maskGenerator = new class((new LanguageHandlerMock(ExtraLanguagesFactory::LANGUAGES))($this)) extends MaskGenerator {
            /** @var array<int, string[]> */
            public array $languageCodes = [];

            public function generateLanguageMaskFromLanguageCodes(array $languageCodes, bool $isAlwaysAvailable = false): int
            {
                $this->languageCodes[] = $languageCodes;

                return parent::generateLanguageMaskFromLanguageCodes($languageCodes, $isAlwaysAvailable);
            }
        };
        $this->handler = $this->createHandler($this->getDatabaseConnection(), true, $maskGenerator);

        $createStruct = new CreateStruct();
        $createStruct->parentTagId = 301;
        $createStruct->mainLanguageCode = 'ger-DE';
        $createStruct->keywords = ['gsw-CH' => 'Hüsli', 'ger-DE' => 'Haus'];
        $createStruct->remoteId = 'new-tag';
        $createStruct->alwaysAvailable = true;
        $tag = $this->handler->create($createStruct);

        $synonymCreateStruct = new SynonymCreateStruct();
        $synonymCreateStruct->mainTagId = $tag->id;
        $synonymCreateStruct->mainLanguageCode = 'eng-GB';
        $synonymCreateStruct->keywords = ['nds-DE' => 'Huus', 'eng-GB' => 'house'];
        $synonymCreateStruct->remoteId = 'new-synonym';
        $synonymCreateStruct->alwaysAvailable = false;
        $this->handler->addSynonym($synonymCreateStruct);

        $this->update($tag->id, ['gsw-CH' => 'Huus', 'eng-GB' => 'house', 'ger-DE' => 'Haus'], 'ger-DE', true);

        self::assertSame([['ger-DE'], ['eng-GB'], ['eng-GB', 'ger-DE']], $maskGenerator->languageCodes);
    }

    /**
     * One translation is changed, one added and one removed. The mask only knows the languages with a bit.
     */
    public function testUpdate(): void
    {
        $tag = $this->update(301, ['eng-GB' => 'mountain', 'gsw-CH' => 'Gebirg', 'eng-US' => 'mount'], 'eng-GB', true);

        self::assertSame([2, 8, self::GSW], $tag->languageIds);
        self::assertSame([['mountain', 2, 11]], $this->fetchTag(301));
        self::assertSame(
            [['eng-GB', 3, 'mountain', 1], ['eng-US', 8, 'mount', 1], ['gsw-CH', 0, 'Gebirg', 1]],
            $this->fetchKeywords(301),
        );
    }

    /**
     * "Always available" and the main language move from one language with a bit to another, the others keep their 0.
     */
    public function testUpdateMainLanguage(): void
    {
        $tag = $this->handler->load(301);
        $this->update(301, $tag->keywords, 'ger-DE', true);
        self::assertSame([['Berg', 4, 7]], $this->fetchTag(301));
        self::assertSame(
            [['eng-GB', 2, 'mountain', 1], ['ger-DE', 5, 'Berg', 1], ['gsw-CH', 0, 'Bärg', 1], ['nds-DE', 0, 'Barg', 1]],
            $this->fetchKeywords(301),
        );

        $this->update(301, $tag->keywords, 'ger-DE', false);
        self::assertSame([['Berg', 4, 6]], $this->fetchTag(301));
        self::assertSame(
            [['eng-GB', 2, 'mountain', 1], ['ger-DE', 4, 'Berg', 1], ['gsw-CH', 0, 'Bärg', 1], ['nds-DE', 0, 'Barg', 1]],
            $this->fetchKeywords(301),
        );
    }

    /**
     * A keyword that is not published, and one in a language nobody here knows, are not part of what is read. So they
     * cannot be part of the new data, and are not removed for that.
     */
    public function testUpdateKeepsWhatWasNotRead(): void
    {
        $this->update(302, ['ger-DE' => 'Dorf'], 'ger-DE', false);
        self::assertSame([['ger-DE', 4, 'Dorf', 1], ['gsw-CH', 0, 'Dörfli', 0]], $this->fetchKeywords(302));

        $this->update(302, ['ger-DE' => 'Dorf', 'gsw-CH' => 'Dorf'], 'ger-DE', false);
        self::assertSame([['ger-DE', 4, 'Dorf', 1], ['gsw-CH', 0, 'Dorf', 1]], $this->fetchKeywords(302));

        $this->update(304, ['eng-GB' => 'cabin'], 'eng-GB', true);
        self::assertSame([['eng-GB', 3, 'cabin', 1], ['xxx-XX', 0, 'other', 1]], $this->fetchKeywords(304));
    }

    public function testCopyAndDelete(): void
    {
        // The code that is no language cannot be copied
        $this->handler->deleteTag(304);
        self::assertSame([], $this->fetchKeywords(304));

        $copy = $this->handler->copySubtree(301, 0);
        self::assertSame([2, 4, self::GSW, self::NDS], $copy->languageIds);
        self::assertSame($this->fetchKeywords(301), $this->fetchKeywords($copy->id));
        $synonyms = $this->handler->loadSynonyms($copy->id);
        self::assertCount(1, $synonyms);
        self::assertSame($this->fetchKeywords(303), $this->fetchKeywords($synonyms[0]->id));

        $this->handler->deleteTag($copy->id);
        self::assertSame([], $this->fetchKeywords($copy->id));
        self::assertSame([], $this->fetchKeywords($synonyms[0]->id));
        self::assertCount(4, $this->fetchKeywords(301));
    }

    public function testMainLanguageNeedsABit(): void
    {
        $before = $this->fetchAll();

        $createStruct = new CreateStruct();
        $createStruct->parentTagId = 0;
        $createStruct->mainLanguageCode = 'gsw-CH';
        $createStruct->keywords = ['gsw-CH' => 'Hüsli', 'eng-GB' => 'house'];
        $createStruct->remoteId = 'new-tag';
        $createStruct->alwaysAvailable = true;
        $synonymCreateStruct = new SynonymCreateStruct();
        $synonymCreateStruct->mainTagId = 301;
        $synonymCreateStruct->mainLanguageCode = 'gsw-CH';
        $synonymCreateStruct->keywords = $createStruct->keywords;
        $synonymCreateStruct->remoteId = 'new-synonym';

        $calls = [
            'create' => fn () => $this->handler->create($createStruct),
            'addSynonym' => fn () => $this->handler->addSynonym($synonymCreateStruct),
            'update' => fn () => $this->update(301, ['gsw-CH' => 'Bärg', 'eng-GB' => 'mountain'], 'gsw-CH', true),
        ];
        foreach ($calls as $name => $call) {
            try {
                $call();
                self::fail($name . ' saves');
            } catch (InvalidArgumentException $e) {
                self::assertStringContainsString('gsw-CH cannot be the main language', $e->getMessage(), $name);
            }
        }

        self::assertSame($before, $this->fetchAll());
    }

    /**
     * Without further languages the database is asked the same as with a core that does not know them, and none of it
     * is about the language id 0.
     */
    public function testSameStatementsWithoutExtraLanguages(): void
    {
        $unaware = $this->record(null);
        $switchedOff = $this->record(false);
        self::assertGreaterThan(30, count($unaware));
        self::assertSame($unaware, $switchedOff);

        $withoutExtra = implode("\n", array_map(static fn (array $statement): string => $statement[0], $switchedOff));
        self::assertStringNotContainsString('extra_language_id', $withoutExtra);

        $own = array_filter(
            $this->record(true),
            static fn (array $statement): bool => str_contains($statement[0], 'SELECT keyword_id, locale FROM eztags_keyword'),
        );
        self::assertNotEmpty($own, 'Such a statement would have been seen');
    }

    /**
     * @param bool|null $isEnabled null for a core that does not know such languages
     *
     * @return array<int, array{string, mixed}>
     */
    private function record(?bool $isEnabled): array
    {
        $connection = DriverManager::getConnection(
            ['driver' => 'pdo_sqlite', 'memory' => true, 'wrapperClass' => RecordingConnection::class],
        );
        self::createSchema($connection, 'sqlite');
        foreach (require self::FIXTURES . 'tags_tree.php' as $table => $rows) {
            foreach ($rows as $row) {
                $connection->insert($table, $row);
            }
        }
        self::insertRows($connection);
        $connection->statements = [];

        $handler = $this->createHandler($connection, $isEnabled);
        $handler->load(202);
        $handler->load(202, ['ger-DE']);
        $handler->loadTagInfo(202);
        $handler->loadTagInfoByRemoteId('kinds-202');
        $handler->loadByRemoteId('kinds-202');
        $handler->loadTagByKeywordAndParentId('immer', 16);
        $handler->loadChildren(16);
        $handler->getChildrenCount(16);
        $handler->loadSynonyms(16);
        $handler->getSynonymCount(16);
        $handler->searchTags('e', 'eng-GB');

        $createStruct = new CreateStruct();
        $createStruct->parentTagId = 16;
        $createStruct->mainLanguageCode = 'ger-DE';
        $createStruct->keywords = ['ger-DE' => 'neu', 'eng-GB' => 'new'];
        $createStruct->remoteId = 'new-tag';
        $createStruct->alwaysAvailable = true;
        $id = $handler->create($createStruct)->id;
        $updateStruct = new UpdateStruct();
        $updateStruct->keywords = ['ger-DE' => 'neuer'];
        $updateStruct->mainLanguageCode = 'ger-DE';
        $updateStruct->remoteId = 'new-tag';
        $updateStruct->alwaysAvailable = false;
        $handler->update($updateStruct, $id);
        $handler->convertToSynonym($id, 202);
        $handler->moveSubtree(202, 0);
        $handler->merge(201, 202);
        $handler->deleteTag(202);

        // The time of the change is another one in each run
        return array_map(static function (array $statement): array {
            if (is_array($statement[1])) {
                unset($statement[1]['modified']);
            }

            return $statement;
        }, $connection->statements);
    }

    private function createHandler(Connection $connection, ?bool $isEnabled = true, ?MaskGenerator $maskGenerator = null): Handler
    {
        $languageHandler = (new LanguageHandlerMock(ExtraLanguagesFactory::LANGUAGES))($this);
        $maskGenerator ??= new MaskGenerator($languageHandler);

        return new Handler(
            new DoctrineDatabase(
                $connection,
                $languageHandler,
                $maskGenerator,
                $isEnabled === null ? null : ExtraLanguagesFactory::create($languageHandler, $isEnabled),
            ),
            new Mapper($languageHandler, $maskGenerator),
        );
    }

    /**
     * @param array<string, string> $keywords
     */
    private function update(int $tagId, array $keywords, string $mainLanguageCode, bool $isAlwaysAvailable): Tag
    {
        $updateStruct = new UpdateStruct();
        $updateStruct->keywords = $keywords;
        $updateStruct->mainLanguageCode = $mainLanguageCode;
        $updateStruct->remoteId = 'extra-' . $tagId;
        $updateStruct->alwaysAvailable = $isAlwaysAvailable;

        return $this->handler->update($updateStruct, $tagId);
    }

    private static function createSchema(Connection $connection, string $database): void
    {
        $statements = preg_split('(;\s*$)m', (string) file_get_contents(self::FIXTURES . 'schema/schema.' . $database . '.sql'));
        self::assertIsArray($statements);
        foreach (array_filter(array_map(trim(...), $statements), static fn (string $statement): bool => $statement !== '') as $statement) {
            $connection->executeStatement($statement);
        }
    }

    private static function insertRows(Connection $connection): void
    {
        foreach (['tags_of_all_kinds.php', 'tags_in_extra_languages.php'] as $file) {
            foreach (require self::FIXTURES . $file as $table => $rows) {
                foreach ($rows as $row) {
                    $connection->insert($table, $row);
                }
            }
        }
    }

    /**
     * @return array<int, array{string, int, int}>
     */
    private function fetchTag(int $tagId): array
    {
        return array_map(
            static fn (array $row): array => [$row[0], (int) $row[1], (int) $row[2]],
            $this->getDatabaseConnection()->fetchAllNumeric(
                'SELECT keyword, main_language_id, language_mask FROM eztags WHERE id = ?',
                [$tagId],
            ),
        );
    }

    /**
     * @return array<int, array{string, int, string, int}>
     */
    private function fetchKeywords(int $tagId): array
    {
        return array_map(
            static fn (array $row): array => [$row[0], (int) $row[1], $row[2], (int) $row[3]],
            $this->getDatabaseConnection()->fetchAllNumeric(
                'SELECT locale, language_id, keyword, status FROM eztags_keyword WHERE keyword_id = ? ORDER BY locale',
                [$tagId],
            ),
        );
    }

    /**
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function fetchAll(): array
    {
        return [
            $this->getDatabaseConnection()->fetchAllAssociative('SELECT * FROM eztags ORDER BY id'),
            $this->getDatabaseConnection()->fetchAllAssociative('SELECT * FROM eztags_keyword ORDER BY keyword_id, locale'),
        ];
    }

    /**
     * @param array<string, string> $keywords
     */
    private static function assertKeywords(array $keywords, Tag $tag): void
    {
        $found = $tag->keywords;
        ksort($found);
        self::assertSame($keywords, $found);
    }

    /**
     * @param \Netgen\TagsBundle\SPI\Persistence\Tags\Tag[] $tags
     *
     * @return int[]
     */
    private static function getIds(array $tags): array
    {
        return array_values(array_map(static fn (Tag $tag): int => $tag->id, $tags));
    }
}
