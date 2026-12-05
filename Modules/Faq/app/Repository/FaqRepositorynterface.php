<?php

namespace Modules\Faq\Repository;

interface FaqRepositorynterface
{
    public function index();

    public function store($request);

    public function update($faq, $request);

    public function delete($faq);
}
