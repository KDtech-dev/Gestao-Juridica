<?php

namespace App\Validation;

use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

class FieldKeyValidator extends Validator
{
    protected function getMessage($attribute, $rule)
    {
        if ($this->hasOwnMessage($attribute, $rule)) {
            return parent::getMessage($attribute, $rule);
        }

        $field = preg_replace('/\.\d+(?=\.|$)/', '', $this->replacePlaceholderInString($attribute));

        return "validation.{$field}.".Str::afterLast(Str::snake($rule), '.');
    }

    private function hasOwnMessage(string $attribute, string $rule): bool
    {
        $attribute = $this->replacePlaceholderInString($attribute);
        $lowerRule = Str::snake($rule);

        if (! is_null($this->getInlineMessage($attribute, $rule))) {
            return true;
        }

        $customKey = "validation.custom.{$attribute}.{$lowerRule}";
        $keys = in_array($rule, $this->sizeRules)
            ? [$customKey.".{$this->getAttributeType($attribute)}", $customKey]
            : $customKey;

        if ($this->getCustomMessageFromTranslator($keys) !== $customKey) {
            return true;
        }

        return ! is_null($this->getFromLocalArray($attribute, $lowerRule, $this->fallbackMessages));
    }
}
