<?php

declare(strict_types=1);

namespace Tests\Advanced\LostBasketDetails;

use App\Application\Checkout\DTOs\LoggedBasketDTO;
use App\Application\Checkout\DTOs\OrderCheckoutRecordDTO;
use App\Application\Checkout\Enums\LostBasketDetailsStatus;
use App\Application\Checkout\Services\LostBasketDetailsService;
use Eris\Generators;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Advanced\Runner\AbstractPropertyTestCase;

/**
 * The rule: the answer holds only details the order lacks, takes a detail only from a basket that fits
 * no other order, and is unsure only when a basket that fits another order holds a detail the order lacks.
 *
 * @phpstan-import-type Piece from CommentPieces
 * @phpstan-import-type Basket from BasketParts
 *
 * @phpstan-type Answer array{status: LostBasketDetailsStatus, giftNote: string|null, vatReliefName: string|null, deliveryDate: string|null}
 */
#[CoversNothing]
final class LostBasketDetailsProperties extends AbstractPropertyTestCase
{
    #[Test]
    public function an_order_without_a_fitting_basket_gets_only_the_day_in_its_comments(): void
    {
        $this->property(self::assertOnlyTheDayInTheComments(...), new CommentPieces(), Generators::bool(), Generators::bool());
    }

    #[Test]
    public function an_order_gets_back_each_detail_it_lost_from_its_own_basket(): void
    {
        $this->property(self::assertEachLostDetail(...), new CommentPieces(), Generators::bool(), new BasketParts());
    }

    #[Test]
    public function a_basket_that_fits_another_order_gives_nothing_from_the_basket(): void
    {
        $this->property(self::assertNothingFromTheBasket(...), new CommentPieces(), Generators::bool(), new BasketParts());
    }

    #[Test]
    public function text_around_the_marker_words_never_changes_the_answer(): void
    {
        $this->property(
            self::assertSameAnswerWithoutFiller(...),
            new CommentPieces(),
            Generators::bool(),
            new BasketParts(),
            Generators::bool(),
            Generators::bool(),
        );
    }

    /**
     * @param list<Piece> $comments
     */
    private static function assertOnlyTheDayInTheComments(array $comments, bool $hasDeliveryDate, bool $fitsOnTotalOnly): void
    {
        self::assertSame(
            [
                'status' => LostBasketDetailsStatus::None,
                'giftNote' => null,
                'vatReliefName' => null,
                'deliveryDate' => self::lostDayInComments($comments, $hasDeliveryDate),
            ],
            self::answer($comments, $hasDeliveryDate, null, $fitsOnTotalOnly),
        );
    }

    /**
     * @param list<Piece> $comments
     * @param Basket $basket
     */
    private static function assertEachLostDetail(array $comments, bool $hasDeliveryDate, array $basket): void
    {
        $giftNote = self::lostGiftNote($comments, $basket);
        $vatReliefName = self::lostVatReliefName($comments, $basket);
        $basketDate = $hasDeliveryDate ? null : $basket['deliveryDate'];

        self::assertSame(
            [
                'status' => [$giftNote, $vatReliefName, $basketDate] === [null, null, null] ? LostBasketDetailsStatus::None : LostBasketDetailsStatus::Found,
                'giftNote' => $giftNote,
                'vatReliefName' => $vatReliefName,
                'deliveryDate' => self::lostDayInComments($comments, $hasDeliveryDate) ?? $basketDate,
            ],
            self::answer($comments, $hasDeliveryDate, BasketParts::logged($basket, fitsAnotherOrder: false)),
        );
    }

    /**
     * @param list<Piece> $comments
     * @param Basket $basket
     */
    private static function assertNothingFromTheBasket(array $comments, bool $hasDeliveryDate, array $basket): void
    {
        $day = self::lostDayInComments($comments, $hasDeliveryDate);
        $isDateLost = ! $hasDeliveryDate && $day === null && $basket['deliveryDate'] !== null;
        $isTextLost = self::lostGiftNote($comments, $basket) !== null || self::lostVatReliefName($comments, $basket) !== null;

        self::assertSame(
            [
                'status' => $isDateLost || $isTextLost ? LostBasketDetailsStatus::Unsure : LostBasketDetailsStatus::None,
                'giftNote' => null,
                'vatReliefName' => null,
                'deliveryDate' => $day,
            ],
            self::answer($comments, $hasDeliveryDate, BasketParts::logged($basket, fitsAnotherOrder: true)),
        );
    }

    /**
     * @param list<Piece> $comments
     * @param Basket $basket
     */
    private static function assertSameAnswerWithoutFiller(
        array $comments,
        bool $hasDeliveryDate,
        array $basket,
        bool $hasBasket,
        bool $fitsAnotherOrder,
    ): void {
        $logged = $hasBasket ? BasketParts::logged($basket, $fitsAnotherOrder) : null;

        self::assertSame(
            self::answer(CommentPieces::withoutFiller($comments), $hasDeliveryDate, $logged),
            self::answer($comments, $hasDeliveryDate, $logged),
        );
    }

    /**
     * @param list<Piece> $comments
     */
    private static function lostDayInComments(array $comments, bool $hasDeliveryDate): ?string
    {
        return $hasDeliveryDate ? null : CommentPieces::day($comments);
    }

    /**
     * @param list<Piece> $comments
     * @param Basket $basket
     */
    private static function lostGiftNote(array $comments, array $basket): ?string
    {
        return CommentPieces::hold($comments, CommentPieces::GIFT) ? null : $basket['giftNote']['words'];
    }

    /**
     * @param list<Piece> $comments
     * @param Basket $basket
     */
    private static function lostVatReliefName(array $comments, array $basket): ?string
    {
        $isFormComplete = $basket['eligible'] === true && $basket['name']['words'] !== null && $basket['condition']['words'] !== null;

        return $isFormComplete && ! CommentPieces::hold($comments, CommentPieces::VAT_RELIEF) ? $basket['name']['words'] : null;
    }

    /**
     * @param list<Piece> $comments
     *
     * @return Answer
     */
    private static function answer(array $comments, bool $hasDeliveryDate, ?LoggedBasketDTO $basket, bool $fitsOnTotalOnly = false): array
    {
        $answer = new LostBasketDetailsService()->resolve(
            new OrderCheckoutRecordDTO(CommentPieces::text($comments), $hasDeliveryDate, $basket, $fitsOnTotalOnly),
        );

        return [
            'status' => $answer->status,
            'giftNote' => $answer->giftNote,
            'vatReliefName' => $answer->vatReliefName,
            'deliveryDate' => $answer->deliveryDate?->format('Y-m-d'),
        ];
    }
}
