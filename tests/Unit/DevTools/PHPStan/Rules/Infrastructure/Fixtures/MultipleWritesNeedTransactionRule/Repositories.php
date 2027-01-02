<?php

declare(strict_types=1);

namespace App\Infrastructure\RuleFixture\Repositories;

use App\Infrastructure\Persistence\EloquentGateway;
use Illuminate\Database\Eloquent\Model;

final class NoteModel extends Model {}

final readonly class UnprotectedRepository
{
    public function __construct(private EloquentGateway $gateway) {}

    public function replace(int $id): void // error
    {
        $this->gateway->deleteWhere(NoteModel::class, 'order_id', $id);
        $this->gateway->insertMany(NoteModel::class, [['order_id' => $id]]);
    }

    public function rename(NoteModel $note): void // error
    {
        $note->save();
        NoteModel::query()->where('parent_id', $note->getKey())->update(['name' => 'Renamed']);
    }

    public function addThroughHelper(int $id): void // error
    {
        $this->gateway->insertOne(NoteModel::class, ['order_id' => $id]);
        $this->markDone($id);
    }

    public function onlyOneInside(int $id): void // error
    {
        $this->gateway->transact(fn(): int => $this->gateway->deleteWhere(NoteModel::class, 'order_id', $id));
        $this->replaceHalfProtected($id);
        $this->markDone($id);
    }

    public function protectedCaller(int $id): void
    {
        $this->gateway->transact(fn() => $this->replaceHalfProtected($id));
    }

    private function replaceHalfProtected(int $id): void // error
    {
        $this->gateway->deleteWhere(NoteModel::class, 'order_id', $id);
        $this->gateway->insertMany(NoteModel::class, [['order_id' => $id]]);
    }

    public function writeAfterCommit(int $id): void // error
    {
        $this->gateway->transact(fn(): int => $this->gateway->deleteWhere(NoteModel::class, 'order_id', $id));
        NoteModel::query()->where('order_id', $id)->incrementEach(['attempts' => 1]);
    }

    private function markDone(int $id): void
    {
        $this->gateway->updateWhere(NoteModel::class, 'order_id', $id, ['done' => true]);
    }
}

final readonly class ProtectedRepository
{
    public function __construct(private EloquentGateway $gateway) {}

    public function save(int $id): void
    {
        $this->gateway->transact(function () use ($id): void {
            $this->gateway->upsertOne(NoteModel::class, ['order_id' => $id], ['order_id']);
            $this->replaceSections($id);
        });
    }

    public function restore(int $id): void
    {
        $this->gateway->transact(fn() => $this->replaceLines($id));
    }

    public function createOrRename(NoteModel $note, bool $isNew): void
    {
        if ($isNew) {
            $note->save();

            return;
        }

        $note->update(['name' => 'Renamed']);
    }

    private function replaceSections(int $id): void
    {
        $this->replaceLines($id);
        $this->gateway->deleteWhere(NoteModel::class, 'parent_id', $id);
    }

    private function replaceLines(int $id): void
    {
        $this->gateway->deleteWhere(NoteModel::class, 'order_id', $id);
        $this->gateway->insertMany(NoteModel::class, [['order_id' => $id]]);
    }
}

final readonly class NoteWriter
{
    public function __construct(private EloquentGateway $gateway) {}

    public function replace(int $id): void
    {
        $this->gateway->deleteWhere(NoteModel::class, 'order_id', $id);
        $this->gateway->insertMany(NoteModel::class, [['order_id' => $id]]);
    }
}
