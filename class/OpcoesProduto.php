<?php

function opcoesProduto(array $produto): array
{
    if (isset($produto['option_groups'])) {
        return json_decode($produto['option_groups'], true, 512, JSON_THROW_ON_ERROR);
    }
    static $catalogo;
    $catalogo ??= json_decode(file_get_contents(__DIR__ . '/../config/opcoes.json'), true, 512, JSON_THROW_ON_ERROR);
    return $catalogo[$produto['id']] ?? [];
}

function lerOpcoesProduto($json): array
{
    if (!is_string($json) || strlen($json) > 100000) {
        throw new InvalidArgumentException('Confira as opções do produto.');
    }
    $groups = json_decode($json, true);
    if (!is_array($groups) || !array_is_list($groups) || count($groups) > 30) {
        throw new InvalidArgumentException('Informe até 30 grupos de opções.');
    }
    foreach ($groups as &$group) {
        $title = is_string($group['title'] ?? null) ? trim($group['title']) : '';
        $min = filter_var($group['min'] ?? null, FILTER_VALIDATE_INT);
        $max = filter_var($group['max'] ?? null, FILTER_VALIDATE_INT);
        $options = $group['options'] ?? null;
        if ($title === '' || strlen($title) > 160 || $min === false || $max === false
            || !is_array($options) || !array_is_list($options) || count($options) > 100
            || $min < 0 || $max < max(1, $min) || $max > count($options)) {
            throw new InvalidArgumentException('Confira os nomes, os limites e a quantidade de opções de cada grupo.');
        }
        foreach ($options as &$option) {
            $name = is_string($option['name'] ?? null) ? trim($option['name']) : '';
            $cents = filter_var($option['cents'] ?? null, FILTER_VALIDATE_INT);
            if ($name === '' || strlen($name) > 160 || $cents === false || $cents < 0 || $cents > 9999999) {
                throw new InvalidArgumentException('Confira o nome e o preço de cada opção.');
            }
            $option = ['name' => $name, 'cents' => $cents];
        }
        unset($option);
        $group = ['title' => $title, 'min' => $min, 'max' => $max, 'options' => $options];
    }
    unset($group);
    return $groups;
}
