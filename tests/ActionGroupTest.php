<?php

namespace Chikara\Tests;

use Chikara\Actions\ActionGroup;
use Chikara\Actions\LinkAction;
use Chikara\Entities\AbilityChecker;
use PHPUnit\Framework\TestCase;

class ActionGroupTest extends TestCase
{
    public function test_a_denied_link_action_stays_out_of_the_group(): void
    {
        $group = new ActionGroup;
        $group->header(new LinkAction('Crea', 'plus', '/new', 'create-record'));
        $group->row(new LinkAction('Apri', 'external-link', '/open/__ID__', 'open-record'));

        $access = new DeniedActionAccess;

        $this->assertSame([], $group->headerActions($access));
        $this->assertSame([], $group->rowActions($access));
        $this->assertSame('', $group->renderHeader($access));
        $this->assertSame('', $group->renderRow($access, '4'));
    }
}

final class DeniedActionAccess implements AbilityChecker
{
    public function allows(?string $ability): bool
    {
        return false;
    }
}
