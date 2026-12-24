<?php

declare(strict_types=1);

namespace Tests\Advanced\ContactForms;

use Eris\Generator;
use Eris\Generators;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Advanced\Runner\AbstractPropertyTestCase;
use Tests\Advanced\Runner\WholeNumber;

#[CoversNothing]
final class ContactTicketProperties extends AbstractPropertyTestCase
{
    private const string EMAIL = 'jane@example.com';

    private const string EMAIL_WITH_A_QUOTED_SPACE = '"jane doe"@example.com';

    private const array ONE_MESSAGE = ['Where is my parcel?'];

    private const array TWO_MESSAGES = ['Where is my parcel?', 'Please cancel my order'];

    #[Test]
    public function one_form_never_gets_two_tickets(): void
    {
        $this->property(
            self::assertOneTicketAtMost(...),
            Generators::elements(self::EMAIL, self::EMAIL_WITH_A_QUOTED_SPACE),
            self::steps(self::ONE_MESSAGE),
        );
    }

    #[Test]
    public function every_form_ends_with_its_ticket_or_a_reported_failure(): void
    {
        $this->property(self::assertEachFormHasATicketOrAReport(...), self::steps(self::TWO_MESSAGES));
    }

    #[Test]
    public function two_forms_from_one_customer_each_keep_their_own_message(): void
    {
        $this->property(self::assertEachTicketHoldsItsOwnMessage(...), self::steps(self::TWO_MESSAGES));
    }

    #[Test]
    public function two_forms_from_one_customer_never_get_a_third_ticket(): void
    {
        $this->property(self::assertTwoTicketsAtMost(...), self::steps(self::TWO_MESSAGES));
    }

    /**
     * @param list<string> $messages
     *
     * @return Generator<mixed> deliveries in order, each one number holding a form and a fault
     */
    private static function steps(array $messages): Generator
    {
        return Generators::seq(WholeNumber::between(0, \count($messages) * \count(Fault::cases()) - 1));
    }

    /**
     * @param list<int> $steps
     */
    private static function assertOneTicketAtMost(string $email, array $steps): void
    {
        self::assertLessThanOrEqual(1, self::finishedHistory($email, self::ONE_MESSAGE, $steps)->helpScout->ticketCount());
    }

    /**
     * @param list<int> $steps
     */
    private static function assertTwoTicketsAtMost(array $steps): void
    {
        self::assertLessThanOrEqual(2, self::finishedHistory(self::EMAIL, self::TWO_MESSAGES, $steps)->helpScout->ticketCount());
    }

    /**
     * @param list<int> $steps
     */
    private static function assertEachFormHasATicketOrAReport(array $steps): void
    {
        $history = self::finishedHistory(self::EMAIL, self::TWO_MESSAGES, $steps);

        foreach (\array_keys(self::TWO_MESSAGES) as $form) {
            self::assertTrue(
                $history->linkedTicketText($form) !== null || $history->failureWasReported($form),
                "Form {$form} has no ticket and nobody was told",
            );
        }
    }

    /**
     * @param list<int> $steps
     */
    private static function assertEachTicketHoldsItsOwnMessage(array $steps): void
    {
        $history = self::finishedHistory(self::EMAIL, self::TWO_MESSAGES, $steps);

        foreach (self::TWO_MESSAGES as $form => $message) {
            if ($history->isCompleted($form)) {
                self::assertStringContainsString($message, $history->linkedTicketText($form) ?? 'no ticket');
            }
        }
    }

    /**
     * @param list<string> $messages
     * @param list<int> $steps
     */
    private static function finishedHistory(string $email, array $messages, array $steps): ContactFormHistory
    {
        $history = new ContactFormHistory($email, $messages);
        $forms = \count($messages);

        foreach ($steps as $step) {
            $history->deliver($step % $forms, Fault::from(\intdiv($step, $forms)));
        }

        $history->finishWithHealthyDeliveries();

        foreach (\array_keys($messages) as $form) {
            self::assertTrue($history->isSettled($form), "Form {$form} is neither completed nor failed after its healthy retries");
        }

        return $history;
    }
}
