<?php

namespace App\Http\Requests\Concerns;

/**
 * Remove chaves de TODA a entrada do request (query string, corpo de formulário e
 * corpo JSON). Remover só da fonte principal deixa a chave vir pela outra (R-01 do M1):
 * all()/validated() juntam query + corpo.
 */
trait ForgetsInput
{
    protected function forgetInput(string ...$keys): void
    {
        foreach ($keys as $key) {
            $this->query->remove($key);
            $this->request->remove($key);

            if ($this->isJson()) {
                $this->json()->remove($key);
            }
        }
    }
}
