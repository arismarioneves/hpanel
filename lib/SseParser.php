<?php

declare(strict_types=1);

namespace HPanel;

/** Leitor incremental de `text/event-stream`: recebe pedaços soltos e devolve só os eventos completos. */
final class SseParser
{
    private string $buffer = '';

    /** @return list<array{0:string, 1:string}> [nome do evento, dados] */
    public function push(string $chunk): array
    {
        $this->buffer .= $chunk;
        // Um `\r` no fim pode ser metade de um `\r\n` que termina no próximo pedaço.
        $hold = str_ends_with($this->buffer, "\r") ? "\r" : '';
        $text = str_replace(["\r\n", "\r"], "\n", $hold === '' ? $this->buffer : substr($this->buffer, 0, -1));
        $blocks = explode("\n\n", $text);
        $this->buffer = array_pop($blocks) . $hold;

        $events = [];
        foreach ($blocks as $block) {
            $name = 'message';
            $data = [];
            foreach (explode("\n", $block) as $line) {
                if (str_starts_with($line, 'event:')) {
                    $name = trim(substr($line, 6));
                } elseif (str_starts_with($line, 'data:')) {
                    $value = substr($line, 5);
                    $data[] = str_starts_with($value, ' ') ? substr($value, 1) : $value;
                }
            }
            if ($data !== []) {
                $events[] = [$name, implode("\n", $data)];
            }
        }
        return $events;
    }
}
