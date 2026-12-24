<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\HelpScout\Resources;

use App\Domain\CustomerService\ValueObjects\SupportAgent;
use App\Presentation\Http\HelpScout\Resources\AgentProfileResource;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(AgentProfileResource::class)]
final class AgentProfileResourceTest extends TestCase
{
    #[Test]
    public function a_profile_carries_every_field(): void
    {
        $agent = new SupportAgent(7, 'agent@example.test', 'Ada', 'Lovelace', 'owner');

        $this->assertSame(
            ['id' => 7, 'email' => 'agent@example.test', 'firstName' => 'Ada', 'lastName' => 'Lovelace', 'role' => 'owner'],
            (new AgentProfileResource($agent))->toArray(new Request()),
        );
    }

    #[Test]
    public function a_profile_without_a_role_omits_it(): void
    {
        $agent = new SupportAgent(7, 'agent@example.test', 'Ada', 'Lovelace');

        $this->assertSame(
            ['id' => 7, 'email' => 'agent@example.test', 'firstName' => 'Ada', 'lastName' => 'Lovelace'],
            (new AgentProfileResource($agent))->toArray(new Request()),
        );
    }
}
