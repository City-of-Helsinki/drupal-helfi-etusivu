<?php

declare(strict_types=1);

namespace Drupal\helfi_etusivu\HelsinkiNearYou\Statistics\DTO;

/**
 * A DTO to store a statistical district.
 *
 * The code is the Servicemap 'statistical_district' origin_id, which is also
 * the area code used by the Aluesarjat PxWeb API.
 *
 * Names are stored per language like
 * \Drupal\helfi_api_base\ServiceMap\DTO\StreetName, so that the presentation
 * layer chooses the language.
 */
final readonly class District {

  public function __construct(
    public string $code,
    public string $fi,
    public string $sv,
    public string $en,
  ) {
  }

  /**
   * Creates an instance from an area code and its names.
   *
   * @param string $code
   *   The area code.
   * @param array<string, string> $names
   *   Names keyed by langcode. Must contain 'fi', the only language every
   *   source provides. These are place names rather than translations, and
   *   Helsinki districts have no English ones.
   *
   * @return self
   *   A new instance.
   *
   * @throws \InvalidArgumentException
   *   Thrown when the code or the Finnish name is missing.
   */
  public static function create(string $code, array $names) : self {
    if (empty($code)) {
      throw new \InvalidArgumentException('Missing area code.');
    }
    if (empty($names['fi'])) {
      throw new \InvalidArgumentException('Missing "fi" name.');
    }

    return new self(
      $code,
      (string) $names['fi'],
      (string) ($names['sv'] ?? $names['fi']),
      (string) ($names['en'] ?? $names['fi']),
    );
  }

  /**
   * Builds a district from administrative division results.
   *
   * @param array<int, array<string, mixed>> $divisions
   *   The division results.
   *
   * @return self
   *   A new instance.
   *
   * @throws \InvalidArgumentException
   *   Thrown when the divisions have no statistical district, or it lacks the
   *   area code or a Finnish name.
   */
  public static function createFromDivisions(array $divisions) : self {
    $byType = array_column($divisions, NULL, 'type');

    // Only the statistical district carries the area code.
    if (empty($byType['statistical_district']['origin_id'])) {
      throw new \InvalidArgumentException('Missing statistical district.');
    }

    // Array union keeps the left operand's keys, so the Finnish-only name of
    // the statistical district fills in only what the sub district lacks.
    $names = ($byType['sub_district']['name'] ?? [])
      + ($byType['statistical_district']['name'] ?? []);

    return self::create(
      (string) $byType['statistical_district']['origin_id'],
      $names,
    );
  }

  /**
   * Gets the district name for the given language.
   *
   * @param string $language
   *   The langcode.
   *
   * @return string
   *   The name, falling back to Finnish.
   */
  public function getName(string $language) : string {
    return match ($language) {
      'sv' => $this->sv,
      'en' => $this->en,
      default => $this->fi,
    };
  }

}
