<?php

declare(strict_types=1);

namespace Netgen\TagsBundle\Tests\Core\Schema;

use function file_get_contents;

use PHPUnit\Framework\TestCase;

use function preg_match;
use function preg_match_all;

/**
 * A language is one bit of a 64 bit number: in a 32 bit column the 31st language does not fit. The SQL files hold
 * the three language columns of the tags with 64 bits, as the schema of the installer does.
 */
final class LanguageColumnsTest extends TestCase
{
    public function testMySqlFilesHoldSixtyFourBits(): void
    {
        $this->assertFilesOf('mysql');
    }

    public function testPostgreSqlFilesHoldSixtyFourBits(): void
    {
        $this->assertFilesOf('postgresql');
    }

    private function assertFilesOf(string $database): void
    {
        $directory = __DIR__ . '/../../../bundle/Resources/sql/';

        $schema = (string) file_get_contents($directory . $database . '/schema.sql');
        self::assertSame(3, preg_match_all('/^\s*`?(?:main_language_id|language_mask|language_id)`? bigint\b/m', $schema));
        self::assertSame(0, preg_match('/^\s*`?(?:main_language_id|language_mask|language_id)`? int/m', $schema));

        $upgrade = (string) file_get_contents($directory . 'upgrade/' . $database . '/3.4/dbupdate-language-columns.sql');
        self::assertSame(3, preg_match_all('/COLUMN `?(?:main_language_id|language_mask|language_id)`? (?:TYPE )?bigint\b/', $upgrade));
    }
}
