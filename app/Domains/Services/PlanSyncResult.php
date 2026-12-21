<?php

declare(strict_types=1);

namespace App\Domains\Services;

final class PlanSyncResult
{
    public int $created = 0;

    public int $attached = 0;

    public int $changed = 0;

    /** @var list<string> */
    public array $conflicts = [];

    /**
     * @param  list<string>  $absent
     * @return array{message:string,error:bool}
     */
    public function summary(int $count, array $absent): array
    {
        $total = $count - count($this->conflicts);
        $message = "Синхронизировано — {$total} из ".$count.'.';
        if ($this->created > 0) {
            $message .= " Опубликовано новых тарифов — {$this->created}.";
        }
        if ($this->attached > 0) {
            $message .= " Привязано существующих — {$this->attached}.";
        }
        if ($this->changed > 0) {
            $message .= " Обновлено цен — {$this->changed}.";
        }
        if ($this->conflicts !== []) {
            $message .= ' Проверьте источник и период у тарифов «'.implode('», «', $this->conflicts).'».';
        }

        if ($absent !== []) {
            $message .= ' У источника больше нет тарифов «'.implode('», «', $absent).'». Они сохранены в каталоге.';
        }

        return ['message' => $message, 'error' => $this->conflicts !== [] || $absent !== []];
    }
}
