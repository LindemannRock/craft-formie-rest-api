<?php
/**
 * LindemannRock Formie REST API
 *
 * @link      https://lindemannrock.com
 * @copyright Copyright (c) 2026 LindemannRock
 */

declare(strict_types=1);

namespace lindemannrock\formierestapi\tests\Integration;

use craft\base\ElementInterface;
use craft\elements\Category;
use craft\elements\db\ElementQuery;
use craft\elements\Entry;
use craft\elements\Tag;
use craft\elements\User;
use lindemannrock\formierestapi\services\FormieTransformerService;
use lindemannrock\formierestapi\tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use verbb\formie\base\Field;
use verbb\formie\elements\Form;
use verbb\formie\elements\Submission;
use verbb\formie\fields\Address;
use verbb\formie\fields\Categories;
use verbb\formie\fields\CustomField;
use verbb\formie\fields\Date;
use verbb\formie\fields\Entries;
use verbb\formie\fields\Group;
use verbb\formie\fields\Name;
use verbb\formie\fields\Password;
use verbb\formie\fields\Phone;
use verbb\formie\fields\Products;
use verbb\formie\fields\Quiz;
use verbb\formie\fields\Recipients;
use verbb\formie\fields\Repeater;
use verbb\formie\fields\Signature;
use verbb\formie\fields\SingleLineText;
use verbb\formie\fields\Survey;
use verbb\formie\fields\Table;
use verbb\formie\fields\Tags;
use verbb\formie\fields\Users;
use verbb\formie\fields\values\AddressFieldValue as AddressValue;
use verbb\formie\fields\values\LikertMultipleRowsFieldValue;
use verbb\formie\fields\values\SingleOptionFieldValue;
use verbb\formie\fields\Variants;
use verbb\formie\models\FieldLayout;

/**
 * @since 3.10.2
 */
#[CoversClass(FormieTransformerService::class)]
final class FormieAdvancedFieldValuesTest extends TestCase
{
    public function testSignatureSubmissionContentIsReturnedExactlyAndRemainsSparseSelectable(): void
    {
        $form = new Form();
        $form->title = $this->nextTestMarker('Formie REST API Signature ', 'form');
        $form->handle = $this->nextTestMarker('formieApiSignature', 'form');

        $layout = new FieldLayout();
        $layout->setPages([
            [
                'label' => 'Page 1',
                'rows' => [[
                    'fields' => [
                        ['type' => Signature::class, 'handle' => 'approvalSignature', 'label' => 'Approval signature'],
                        ['type' => SingleLineText::class, 'handle' => 'notes', 'label' => 'Notes'],
                    ],
                ]],
            ],
        ]);
        $form->setFormLayout($layout);
        $this->saveTestElement($form);

        $storedSignature = 'data:image/png;base64,' . base64_encode('formie-submission-signature-not-an-api-hmac');
        $submission = new Submission();
        $submission->setForm($form);
        $submission->title = $this->nextTestMarker('Formie REST API Signature ', 'submission');
        $submission->setFieldValue('approvalSignature', $storedSignature);
        $submission->setFieldValue('notes', 'Authorized reader note');
        $this->saveTestElement($submission);

        $transformer = new FormieTransformerService();
        $allFields = $transformer->transformSubmissionFields($submission);

        self::assertArrayHasKey('approvalSignature', $allFields, 'A populated Signature field must not be omitted.');
        self::assertSame('Signature', $allFields['approvalSignature']['type']);
        self::assertSame($storedSignature, $allFields['approvalSignature']['value'], 'The stored data URL must not be transformed or truncated.');
        self::assertNotSame(base64_decode(substr($storedSignature, strlen('data:image/png;base64,')), true), $allFields['approvalSignature']['value'], 'The stored data URL must not be decoded.');
        self::assertNotSame(hash_hmac('sha256', "GET\n/api/v1/formie/submissions/1\n1234567890\n", 'signing-secret'), $allFields['approvalSignature']['value'], 'Formie submission content is not the API request HMAC signature.');

        $signatureOnly = $transformer->transformSubmissionFields($submission, ['approvalSignature']);
        self::assertSame(['approvalSignature'], array_keys($signatureOnly));
        self::assertSame($storedSignature, $signatureOnly['approvalSignature']['value']);

        $notesOnly = $transformer->transformSubmissionFields($submission, ['notes']);
        self::assertSame(['notes'], array_keys($notesOnly), 'Omitting the Signature handle from fields= must omit its content.');
        self::assertSame('Authorized reader note', $notesOnly['notes']['value']);

        $signatureField = new Signature(['handle' => 'emptySignature', 'label' => 'Empty signature']);
        self::assertNull($transformer->processFieldValue($signatureField, ''), 'An empty Signature remains null.');
    }

    public function testStructuredAndNestedFieldFamiliesKeepTheirDocumentedShapes(): void
    {
        $transformer = new FormieTransformerService();

        $addressField = new Address(['handle' => 'officeAddress', 'label' => 'Office address']);
        $address = new AddressValue([
            'address1' => '123 Test Street',
            'city' => 'Dubai',
            'state' => 'Dubai',
            'zip' => '00000',
            'country' => 'AE',
            'countryOption' => 'United Arab Emirates',
        ]);
        self::assertSame([
            'address1' => '123 Test Street',
            'city' => 'Dubai',
            'state' => 'Dubai',
            'zip' => '00000',
            'country' => 'AE',
            'countryOption' => 'United Arab Emirates',
        ], $transformer->processFieldValue($addressField, $address));

        $group = $this->nestedField(new Group(['handle' => 'contactGroup', 'label' => 'Contact group']));
        self::assertSame(
            ['nestedText' => 'Group value'],
            $transformer->processFieldValue($group, $group->normalizeValue(['nestedText' => 'Group value'], null)),
        );

        $repeater = $this->nestedField(new Repeater(['handle' => 'contactRows', 'label' => 'Contact rows']));
        self::assertSame(
            [['nestedText' => 'First row'], ['nestedText' => 'Second row']],
            $transformer->processFieldValue($repeater, $repeater->normalizeValue([
                ['nestedText' => 'First row'],
                ['nestedText' => 'Second row'],
            ], null)),
        );

        $table = new Table([
            'handle' => 'orderLines',
            'label' => 'Order lines',
            'columns' => [
                'col1' => ['heading' => 'Item', 'handle' => 'item', 'type' => 'singleline'],
                'col2' => ['heading' => 'Quantity', 'handle' => 'quantity', 'type' => 'number'],
                'col3' => ['heading' => 'Approved', 'handle' => 'approved', 'type' => 'checkbox'],
                'col4' => ['heading' => 'Divider', 'handle' => 'divider', 'type' => 'heading'],
            ],
        ]);
        self::assertSame([
            ['item' => 'Widget', 'quantity' => 2.0, 'approved' => true],
        ], $transformer->processFieldValue($table, [[
            'col1' => 'Widget',
            'col2' => '2',
            'col3' => '1',
            'col4' => 'must not leak',
        ]]));

        $recipients = new Recipients([
            'handle' => 'notifyTeams',
            'label' => 'Notify teams',
            'displayType' => 'checkboxes',
            'options' => [
                ['label' => 'Support', 'value' => 'support@example.test'],
                ['label' => 'Sales', 'value' => 'sales@example.test'],
            ],
        ]);
        self::assertSame([
            ['label' => 'Support', 'value' => 'support@example.test'],
            ['label' => 'Sales', 'value' => 'sales@example.test'],
        ], $transformer->processFieldValue(
            $recipients,
            $recipients->normalizeValue(['support@example.test', 'sales@example.test'], null),
        ));

        $password = new Password(['handle' => 'accountPassword', 'label' => 'Account password']);
        self::assertNull($transformer->processFieldValue($password, '$2y$13$stored-password-hash-must-not-leak'));
    }

    public function testContactAndDateValuesPreserveClientResponseTypes(): void
    {
        $transformer = new FormieTransformerService();
        $name = new Name();
        self::assertSame('Alex Chen', $transformer->processFieldValue($name, $name->normalizeValue('Alex Chen', null)));

        $phone = new Phone(['countryEnabled' => false]);
        $value = $phone->normalizeValue(['number' => '2025550123', 'country' => 'US'], null);
        self::assertSame('2025550123', $transformer->processFieldValue($phone, $value));
        $details = $transformer->processFieldValue(new Phone(['countryEnabled' => true]), $value);
        self::assertIsArray($details);
        self::assertSame('+1', $details['countryCode']);
        self::assertSame('+1 202-555-0123', $details['international']);

        $date = new Date();
        $value = $date->normalizeValue('2026-05-12 10:20:00', null);
        $expected = new \DateTimeImmutable('2026-05-12 10:20:00', new \DateTimeZone(\Craft::$app->getTimeZone()));
        self::assertSame($expected->format(DATE_ATOM), $transformer->processFieldValue($date, $value));

        $range = new Date(['collectMode' => Date::COLLECT_RANGE, 'displayType' => 'datePicker']);
        $value = $range->normalizeValue(['start' => '2026-05-12 10:20:00'], null);
        self::assertSame(['start' => $expected->format(DATE_ATOM), 'end' => null], $transformer->processFieldValue($range, $value));
    }

    public function testFormMetadataKeepsRestSettingNamesAndPlainTextInstructions(): void
    {
        $form = new Form();
        $layout = new FieldLayout();
        $layout->setPages([['label' => 'Page 1', 'rows' => [['fields' => [[
            'type' => \verbb\formie\fields\FileUpload::class,
            'label' => 'Attachment',
            'handle' => 'attachment',
            'instructions' => 'Choose a file',
            'maxFileSize' => '12',
        ]]]]]]);
        $form->setFormLayout($layout);

        $metadata = (new FormieTransformerService())->getFormFields($form)[0];
        self::assertSame('Choose a file', $metadata['instructions']);
        self::assertSame(12, $metadata['settings']['sizeLimit']);
        self::assertArrayNotHasKey('maxFileSize', $metadata['settings']);
        self::assertArrayNotHasKey('builderLocked', $metadata['settings']);
    }

    public function testQuestionnaireOptionsKeepLabelsAndSubmittedOrder(): void
    {
        $transformer = new FormieTransformerService();
        $alpha = ['label' => 'Alpha', 'value' => 'alpha'];
        $beta = ['label' => 'Beta', 'value' => 'beta'];
        $config = ['options' => [$alpha, $beta]];
        foreach ([new Quiz($config), new Survey(['displayType' => 'radio'] + $config)] as $field) {
            self::assertSame($beta, $transformer->processFieldValue($field, $field->normalizeValue('beta', null)));
        }

        foreach ([new Quiz(['displayType' => 'checkboxes'] + $config), new Survey(['displayType' => 'rank'] + $config)] as $field) {
            $answers = $field->normalizeValue(['beta', 'alpha'], null);
            self::assertSame([$beta, $alpha], $transformer->processFieldValue($field, $answers));
        }
    }

    public function testDisplayContentAndBuilderNotesDoNotBecomeAnswers(): void
    {
        $layout = new FieldLayout();
        $layout->setPages([['label' => 'Page', 'rows' => [['fields' => [
            ['type' => \verbb\formie\fields\Content::class, 'handle' => 'intro', 'label' => 'Introduction'],
            ['type' => \verbb\formie\fields\Note::class, 'handle' => 'memo', 'label' => 'Editor memo'],
            ['type' => SingleLineText::class, 'handle' => 'answer', 'label' => 'Answer'],
        ]]]]]);
        $form = new Form();
        $form->setFormLayout($layout);
        $submission = new Submission();
        $submission->setForm($form);
        $submission->setFieldValue('answer', 'Visitor answer');

        $transformer = new FormieTransformerService();
        self::assertSame(['intro', 'answer'], array_column($transformer->getFormFields($form), 'handle'));
        self::assertSame(['answer'], array_keys($transformer->transformSubmissionFields($submission)));
    }

    public function testSurveyMatrixReturnsSelectionsByRow(): void
    {
        $field = new Survey(['displayType' => Survey::DISPLAY_LIKERT, 'multipleRowsEnabled' => true]);
        $value = new LikertMultipleRowsFieldValue([
            'speed' => new SingleOptionFieldValue('Fast', 'fast', true),
            'quality' => new SingleOptionFieldValue('Excellent', 'excellent', true),
        ], ['speed' => 'Speed', 'quality' => 'Quality']);

        $transformer = new FormieTransformerService();
        $rows = $transformer->processFieldValue($field, $value);
        self::assertSame(['speed', 'quality'], array_keys($rows));
        self::assertSame('fast', $rows['speed']['value']);
        self::assertSame('Excellent', $rows['quality']['label']);
        self::assertNull($transformer->processFieldValue($field, new LikertMultipleRowsFieldValue()));
    }

    public function testCustomLinkReturnsItsStoredAndResolvedParts(): void
    {
        $field = new CustomField();
        $url = 'https://example.test/lab';
        $value = $field->normalizeValue(['type' => 'url', 'value' => $url], null);
        $transformer = new FormieTransformerService();

        $link = $transformer->processFieldValue($field, $value);
        self::assertSame('url', $link['type']);
        self::assertSame($url, $link['value']);
        self::assertSame($url, $link['url']);
        self::assertSame($value->getLabel(), $link['label']);
        self::assertNull($transformer->processFieldValue($field, $field->normalizeValue('', null)));
    }

    public function testEverySupportedRelationshipFamilyReturnsElementShapes(): void
    {
        $transformer = new FormieTransformerService();

        $entry = new Entry(['id' => 101, 'title' => 'Reference entry', 'slug' => 'reference-entry']);
        $category = new Category(['id' => 102, 'title' => 'Reference category', 'slug' => 'reference-category']);
        $tag = new Tag(['id' => 103, 'title' => 'Reference tag', 'slug' => 'reference-tag']);
        $user = new User([
            'id' => 104,
            'fullName' => 'API Reader',
            'email' => 'reader@example.test',
            'username' => 'api-reader',
        ]);
        $product = new Entry(['id' => 105, 'title' => 'Reference product', 'slug' => 'reference-product']);
        $variant = new Entry(['id' => 106, 'title' => 'Reference variant', 'slug' => 'reference-variant']);

        $cases = [
            [new Entries(['handle' => 'relatedEntries']), $entry, ['id' => 101, 'title' => 'Reference entry', 'slug' => 'reference-entry']],
            [new Categories(['handle' => 'relatedCategories']), $category, ['id' => 102, 'title' => 'Reference category', 'slug' => 'reference-category']],
            [new Tags(['handle' => 'relatedTags']), $tag, ['id' => 103, 'title' => 'Reference tag', 'slug' => 'reference-tag']],
            [new Users(['handle' => 'relatedUsers']), $user, ['id' => 104, 'fullName' => 'API Reader', 'email' => 'reader@example.test', 'username' => 'api-reader']],
            [$this->fieldWithoutConstructor(Products::class), $product, ['id' => 105, 'title' => 'Reference product', 'slug' => 'reference-product']],
            [$this->fieldWithoutConstructor(Variants::class), $variant, ['id' => 106, 'title' => 'Reference variant', 'slug' => 'reference-variant']],
        ];

        foreach ($cases as [$field, $element, $expected]) {
            self::assertSame([$expected], $transformer->processFieldValue(
                $field,
                $this->cachedElementQuery($element),
            ));
        }
    }

    public function testGenericFallbackKeepsStringsAndJsonEncodesStructuredValues(): void
    {
        $transformer = new FormieTransformerService();
        $field = new SingleLineText(['handle' => 'customValue', 'label' => 'Custom value']);

        self::assertSame('Exact string', $transformer->processFieldValue($field, 'Exact string'));
        self::assertSame('{"nested":"value"}', $transformer->processFieldValue($field, ['nested' => 'value']));
    }

    /**
     * @template T of Group|Repeater
     * @param T $field
     * @return T
     */
    private function nestedField(Group|Repeater $field): Group|Repeater
    {
        $field->setRows([[
            'fields' => [[
                'type' => SingleLineText::class,
                'handle' => 'nestedText',
                'label' => 'Nested text',
            ]],
        ]]);

        return $field;
    }

    private function cachedElementQuery(ElementInterface $element): ElementQuery
    {
        $query = new ElementQuery($element::class);
        $query->setCachedResult([$element]);

        return $query;
    }

    /**
     * Instantiate an optional Formie field without booting its integration.
     *
     * @param class-string<Field> $fieldClass
     */
    private function fieldWithoutConstructor(string $fieldClass): Field
    {
        $field = (new \ReflectionClass($fieldClass))->newInstanceWithoutConstructor();
        self::assertInstanceOf(Field::class, $field);

        return $field;
    }
}
