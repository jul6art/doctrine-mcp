<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Mapping;

use Jul6Art\DoctrineMcp\Tests\Fixtures\Entity\CardPayment;
use Jul6Art\DoctrineMcp\Tests\Fixtures\Entity\Customer;
use Jul6Art\DoctrineMcp\Tests\Fixtures\Entity\Invoice;
use Jul6Art\DoctrineMcp\Tests\Fixtures\Entity\Payment;
use Jul6Art\DoctrineMcp\Tests\Fixtures\Entity\Timestamped;
use Jul6Art\DoctrineMcp\Tests\KernelCase;

/**
 * Every test here runs with a database that does not answer: the mapping does not need it.
 */
final class MappingToolsTest extends KernelCase
{
    private const string INVOICE = Invoice::class;

    public function testDescribeEntity(): void
    {
        $data = $this->data($this->boot(), 'describe_entity', ['entity' => self::INVOICE]);

        self::assertSame('fac', $data['table']);
        $fields = array_column($data['fields'], null, 'property');
        self::assertSame(['property' => 'number', 'column' => 'num_fac', 'type' => 'string', 'nullable' => false, 'unique' => true, 'length' => 20], $fields['number']);
        self::assertSame(['draft', 'paid'], $fields['status']['enum_cases']);
        self::assertSame('draft', $fields['status']['database_default']);
        self::assertSame([12, 2], [$fields['total']['precision'], $fields['total']['scale']]);
        self::assertSame('billing_city', $fields['billing.city']['column']);
        self::assertStringEndsWith('Timestamped', $fields['createdAt']['declared_in']);

        $relations = array_column($data['relations'], null, 'property');
        self::assertSame([['column' => 'cli_id', 'references' => 'id', 'nullable' => false]], $relations['customer']['join_columns']);
        self::assertTrue($relations['customer']['owning_side']);
        self::assertSame('invoices', $relations['customer']['other_side']);
        self::assertFalse($relations['lines']['owning_side']);
        self::assertTrue($relations['lines']['orphan_removal']);
        self::assertSame(['persist', 'remove'], $relations['lines']['cascade']);
        self::assertSame('fac_tag', $relations['tags']['join_table']);

        self::assertSame([['columns' => ['status'], 'unique' => false, 'name' => 'idx_fac_status']], $data['indexes']);
        self::assertSame([['event' => 'prePersist', 'method' => 'stamp']], $data['callbacks']);
        self::assertSame('recompute', $data['entity_listeners'][0]['method']);
        self::assertSame('postFlush', $data['listeners_of_every_entity'][0]['event']);
    }

    public function testAFailedIntegrationDoesNotHideTheMapping(): void
    {
        $answer = $this->answer($this->boot(), 'describe_entity', ['entity' => 'Tag']);

        self::assertTrue($answer['ok']);
        self::assertNotEmpty($answer['data']['fields']);
        self::assertStringContainsString('broken', $answer['untrusted_data']['marks_error']);
        self::assertStringNotContainsString('s3cret', $answer['untrusted_data']['marks_error']);
        self::assertStringContainsString('incomplete', $answer['hints'][1]);
        // Unknown is not "none".
        self::assertSame(['read' => false], $answer['data']['database']);
        self::assertStringContainsString('unknown, not absent', $answer['hints'][2]);
        self::assertStringNotContainsString('s3cret', $answer['untrusted_data']['database_error']);
    }

    public function testTheAnswerSaysThatOnlyDeclaredWritersAreListed(): void
    {
        $hints = $this->answer($this->boot(), 'describe_entity', ['entity' => 'Tag'])['hints'];

        self::assertStringContainsString('search the code before saying that nothing does', $hints[0]);
    }

    public function testInheritanceFiltersAndMarks(): void
    {
        $kernel = $this->boot();

        $payment = $this->data($kernel, 'describe_entity', ['entity' => 'cardpayment']);
        self::assertSame('single_table', $payment['inheritance']['strategy']);
        self::assertSame('kind', $payment['inheritance']['column']);
        self::assertSame(Payment::class, $payment['inheritance']['root']);
        self::assertSame(CardPayment::class, $payment['inheritance']['values']['card']);

        $customer = $this->data($kernel, 'describe_entity', ['entity' => str_replace('\\', '/', Customer::class)]);
        self::assertSame('alias.active = true', $customer['sql_filters'][0]['condition']);
        self::assertSame([['name' => 'personal_data', 'property' => 'email', 'meaning' => 'Never log it.']], $customer['marks']);
        self::assertSame('extra_lazy', $customer['relations'][0]['fetch']);
        self::assertArrayNotHasKey('sql_filters', $payment);
    }

    public function testAnAmbiguousShortNameIsNeverGuessed(): void
    {
        $error = $this->answer($this->boot(), 'describe_entity', ['entity' => 'Invoice'])['error'];

        self::assertSame('ambiguous_entity', $error['code']);
        self::assertStringContainsString('Archive\Invoice', $error['message']);
        self::assertStringContainsString('Entity\Invoice', $error['message']);
    }

    public function testAnUnknownNameSuggestsTheClosest(): void
    {
        $error = $this->answer($this->boot(), 'describe_entity', ['entity' => 'Custommer'])['error'];

        self::assertSame('unknown_entity', $error['code']);
        self::assertStringContainsString(Customer::class, $error['hint']);
    }

    public function testFindColumn(): void
    {
        $kernel = $this->boot();
        $find = fn (string $column, ?string $table = null): array => array_map(
            static fn (array $match): string => $match['table'].' '.$match['kind'].' '.$match['property'],
            $this->data($kernel, 'find_column', ['column' => $column, 'table' => $table])['matches'],
        );

        self::assertSame(['fac field number'], $find('NUM_FAC'));
        self::assertSame(['fac many_to_one customer'], $find('cli_id'));
        self::assertSame(['fac_tag many_to_many tags'], $find('tag_id'));
        self::assertSame(['payment discriminator '], $find('kind'));
        self::assertSame(['payment many_to_one invoice'], $find('invoice_id', 'payment'));
        self::assertSame([], $find('num_fac', 'customer'));
    }

    public function testListEntities(): void
    {
        $kernel = $this->boot();

        $all = $this->data($kernel, 'list_entities');
        self::assertSame(8, $all['total']);
        self::assertNotContains(Timestamped::class, array_column($all['entities'], 'entity'));

        $some = $this->answer($kernel, 'list_entities', ['query' => 'payment', 'limit' => 1]);
        self::assertSame(3, $some['data']['total']);
        self::assertCount(1, $some['data']['entities']);
        self::assertTrue($some['truncated']);
    }

    public function testRelationGraph(): void
    {
        $kernel = $this->boot();

        $near = $this->data($kernel, 'relation_graph', ['entity' => 'InvoiceLine']);
        self::assertSame(<<<'MERMAID'
            erDiagram
                InvoiceLine
                Invoice
                InvoiceLine }o--|| Invoice : "invoice"
            MERMAID, $near['mermaid']);

        $far = $this->data($kernel, 'relation_graph', ['entity' => 'InvoiceLine', 'depth' => 2]);
        self::assertStringContainsString('Invoice }o--o{ Tag : "tags"', $far['mermaid']);
        self::assertStringContainsString('Invoice }o--|| Customer : "customer"', $far['mermaid']);
        self::assertStringContainsString('Payment }o--o| Invoice : "invoice"', $far['mermaid']);
        // Inherited from Payment: drawn once.
        self::assertStringNotContainsString('CardPayment', $far['mermaid']);
    }

    public function testBadArguments(): void
    {
        $kernel = $this->boot();

        foreach ([[], ['entity' => ''], ['entity' => 12], ['entity' => 'Tag', 'colour' => 'red']] as $input) {
            self::assertSame('invalid_input', $this->answer($kernel, 'describe_entity', $input)['error']['code']);
        }
        self::assertSame('invalid_input', $this->answer($kernel, 'relation_graph', ['entity' => 'Tag', 'depth' => 9])['error']['code']);
        self::assertSame('unknown_tool', $this->answer($kernel, 'drop_database')['error']['code']);
    }
}
