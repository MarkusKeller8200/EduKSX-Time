<?php

namespace App\Time;

/** Abschnitt der Tagesachse: Arbeit, gestempelte oder gesetzliche Pause (Unix-Sekunden). */
final readonly class Segment
{
    public const WORK = 'work';

    public const BREAK = 'break';

    public const LEGAL_BREAK = 'legal_break';

    public function __construct(public string $type, public int $from, public int $until) {}

    public function seconds(): int
    {
        return $this->until - $this->from;
    }

    /** @return array{type: string, from: string, until: string} */
    public function toArray(): array
    {
        return ['type' => $this->type, 'from' => gmdate('Y-m-d\TH:i:s\Z', $this->from), 'until' => gmdate('Y-m-d\TH:i:s\Z', $this->until)];
    }
}
