<?php
namespace App\Exceptions;
use RuntimeException;
class DuplicateReviewException extends RuntimeException
{
    public function __construct() { parent::__construct('Bạn đã đánh giá sản phẩm này rồi.'); }
}
