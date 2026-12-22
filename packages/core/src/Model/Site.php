<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

use DeltaQa\Cms\Core\Json\JsonObject;

/**
 * The state of a site, as Delta-QA holds it.
 *
 * It is what its CMS declared, its boxes, and its last check.
 */
final class Site {

  /**
   * Constructs a new Site object.
   *
   * @param string $id
   *   The site at Delta-QA.
   * @param string $url
   *   Its address.
   * @param string $name
   *   Its name.
   * @param string $cms
   *   Its CMS, as Delta-QA wrote it: the API may add a value.
   * @param string $cmsVersion
   *   The version of its CMS.
   * @param string $language
   *   Its language.
   * @param string $timezone
   *   Its time zone.
   * @param \DeltaQa\Cms\Core\Model\AutoVerify $autoVerify
   *   Which updates launch a check by themselves.
   * @param \DeltaQa\Cms\Core\Model\Verification|null $lastVerification
   *   The last check that finished. NULL before the first one.
   * @param \DeltaQa\Cms\Core\Model\FailedVerification|null $lastFailedVerification
   *   The latest check, when it could not finish. NULL when it did.
   */
  public function __construct(
    public readonly string $id,
    public readonly string $url,
    public readonly string $name,
    public readonly string $cms,
    public readonly string $cmsVersion,
    public readonly string $language,
    public readonly string $timezone,
    public readonly AutoVerify $autoVerify,
    public readonly ?Verification $lastVerification,
    public readonly ?FailedVerification $lastFailedVerification,
  ) {
  }

  /**
   * Reads what Delta-QA answered.
   *
   * @internal
   */
  public static function fromJson(JsonObject $json): self {
    $last = $json->optionalObject('lastVerification');
    $failed = $json->optionalObject('lastFailedVerification');

    return new self(
      $json->string('id'),
      $json->string('url'),
      $json->string('name'),
      $json->string('cms'),
      $json->string('cmsVersion'),
      $json->string('language'),
      $json->string('timezone'),
      AutoVerify::fromJson($json->object('autoVerify')),
      $last === NULL ? NULL : Verification::fromJson($last),
      $failed === NULL ? NULL : FailedVerification::fromJson($failed),
    );
  }

  /**
   * Returns how many pages of the last check wait for a judgement.
   *
   * It is the number the admin shows.
   */
  public function pendingPages(): int {
    return $this->lastVerification === NULL ? 0 : $this->lastVerification->pendingPages;
  }

}
