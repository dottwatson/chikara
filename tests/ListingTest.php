<?php

namespace Chikara\Tests;

use Chikara\Entities\Column;
use Chikara\Entities\EntityBlueprint;
use Chikara\Entities\Listing;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ListingTest extends TestCase
{
    public function test_mixed_order_places_custom_columns_among_scheme_columns(): void
    {
        $list = $this->listing();
        $list->addColumn(Column::custom('cover')->label('Cover'));
        $list->addColumn(Column::custom('title')->label('Titolo'));

        $list->order('cover', 'title', 'status', 'published_at');

        $this->assertSame(['cover', 'title', 'status', 'published_at'], $this->names($list));
    }

    public function test_partial_order_puts_named_custom_columns_first_and_unnamed_custom_columns_last(): void
    {
        $list = $this->listing();
        $list->addColumn(Column::custom('cover')->label('Cover'));
        $list->addColumn(Column::custom('title')->label('Titolo'));

        $list->order('cover', 'status');

        $this->assertSame(['cover', 'status', 'published_at', 'title'], $this->names($list));
    }

    public function test_order_with_only_scheme_names_keeps_custom_columns_last(): void
    {
        $list = $this->listing();
        $list->addColumn(Column::custom('cover')->label('Cover'));
        $list->addColumn(Column::custom('title')->label('Titolo'));

        $list->order('status', 'published_at');

        $this->assertSame(['status', 'published_at', 'cover', 'title'], $this->names($list));
    }

    public function test_empty_order_keeps_scheme_columns_then_custom_columns(): void
    {
        $list = $this->listing();
        $list->addColumn(Column::custom('cover')->label('Cover'));
        $list->addColumn(Column::custom('title')->label('Titolo'));

        $list->order();

        $this->assertSame(['status', 'published_at', 'cover', 'title'], $this->names($list));
    }

    public function test_unknown_name_throws(): void
    {
        $list = $this->listing();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('order() richiede una colonna dello scheme o una colonna custom [missing].');

        $list->order('missing');
    }

    public function test_repeated_name_throws(): void
    {
        $list = $this->listing();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Il campo [status] è ripetuto in order().');

        $list->order('status', 'status');
    }

    public function test_non_listable_scheme_name_is_ignored(): void
    {
        $list = $this->listing();
        $list->addColumn(Column::custom('cover')->label('Cover'));

        $list->order('payload', 'cover', 'status');

        $this->assertSame(['cover', 'status', 'published_at'], $this->names($list));
    }

    public function test_custom_name_that_was_never_added_throws(): void
    {
        $list = $this->listing();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('order() richiede una colonna dello scheme o una colonna custom [title].');

        $list->order('title');
    }

    private function listing(): Listing
    {
        $blueprint = new EntityBlueprint;
        $blueprint->string('status');
        $blueprint->dateTime('published_at');
        $blueprint->json('payload');

        return new Listing($blueprint);
    }

    /**
     * @return list<string>
     */
    private function names(Listing $list): array
    {
        return array_map(
            fn (Column $column): string => $column->name,
            $list->columns(),
        );
    }
}
