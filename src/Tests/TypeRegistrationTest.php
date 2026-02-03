<?php

namespace Ethernick\ActivityPubLongFormat\Tests;

use Ethernick\ActivityPubCore\Services\ActivityPubTypes;
use Ethernick\ActivityPubLongFormat\Http\Controllers\ArticleController;
use Tests\TestCase;

class TypeRegistrationTest extends TestCase
{
    /** @test */
    public function it_registers_article_activity_type()
    {
        $types = new ActivityPubTypes();
        $allTypes = $types->all();

        $this->assertArrayHasKey('Article', $allTypes, 'Article type is not registered');
        $this->assertEquals('Article', $allTypes['Article']['label']);
        $this->assertEquals(ArticleController::class, $allTypes['Article']['controller'], 'Controller mismatch');
        $this->assertEquals(['articles'], ActivityPubTypes::getCollections('Article'));
        $this->assertEquals(ArticleController::class, ActivityPubTypes::getController('Article'));
    }
}
