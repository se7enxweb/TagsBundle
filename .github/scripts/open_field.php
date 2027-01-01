<?php

declare(strict_types=1);

/**
 * Opens the page that creates content with a required and an optional tags field, and looks whether the script of the
 * field finds the required one. Run in the folder of the project: open_field.php <address of the website> <the script>.
 */

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;

require getcwd() . '/vendor/autoload.php';

[, $website, $script] = $argv;

(new Dotenv())->bootEnv(getcwd() . '/.env');
$kernel = new Kernel('prod', false);
$kernel->boot();
$repository = $kernel->getContainer()->get('test.repository');
$repository->getPermissionResolver()->setCurrentUserReference($repository->getUserService()->loadUser(14));

$types = $repository->getContentTypeService();
$create = $types->newContentTypeCreateStruct(uniqid('tagged_', false));
$create->mainLanguageCode = 'eng-GB';
$create->names = ['eng-GB' => 'Tagged'];
$create->nameSchema = '<required>';
foreach (['required' => true, 'optional' => false] as $identifier => $isRequired) {
    $field = $types->newFieldDefinitionCreateStruct($identifier, 'eztags');
    $field->names = ['eng-GB' => ucfirst($identifier)];
    $field->isRequired = $isRequired;
    $field->position = $isRequired ? 1 : 2;
    $create->addFieldDefinition($field);
}
$type = $types->createContentType($create, [$types->loadContentTypeGroup(1)]);
$types->publishContentTypeDraft($type);

$curl = curl_init();
curl_setopt_array($curl, [CURLOPT_COOKIEFILE => '', CURLOPT_FOLLOWLOCATION => true, CURLOPT_RETURNTRANSFER => true]);
$open = static function (string $path, ?array $data = null) use ($curl, $website): DOMXPath {
    curl_setopt($curl, CURLOPT_URL, $website . $path);
    curl_setopt($curl, CURLOPT_HTTPGET, true);
    if ($data !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($data));
    }
    $html = (string) curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    echo $status, ' ', $path, ' ', curl_getinfo($curl, CURLINFO_EFFECTIVE_URL), "\n";
    if ($status !== 200) {
        fwrite(STDERR, substr(trim(strip_tags($html)), 0, 2000) . "\n");

        exit(1);
    }
    $document = new DOMDocument();
    $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);

    return new DOMXPath($document);
};

$token = $open('/admin/login')->evaluate('string(//input[@name="_csrf_token"]/@value)');
$open('/admin/login_check', ['_username' => 'admin', '_password' => 'publish', '_csrf_token' => $token]);
$page = $open('/admin/content/create/nodraft/' . $type->identifier . '/eng-GB/2');

// ".a.b .c" in the words of XPath
$find = static function (string $selector) use ($page): int {
    $path = '';
    foreach (explode(' ', $selector) as $element) {
        $path .= '//*';
        foreach (explode('.', ltrim($element, '.')) as $class) {
            $path .= "[contains(concat(' ', normalize-space(@class), ' '), ' " . $class . " ')]";
        }
    }

    return $page->query($path)->length;
};

preg_match("/SELECTOR_FIELD = '([^']+)'/", (string) file_get_contents($script), $match);
$fields = $find('.ez-field-edit--eztags');
$found = $find($match[1]);
echo $fields, ' tags fields on the page, "', $match[1], '" finds ', $found, "\n";

exit($fields === 2 && $found === 1 ? 0 : 1);
