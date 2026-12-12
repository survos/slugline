<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

/** The regular expressions Lantern's attributes are checked against (XSD regex, anchored by the schema). */
final class Pattern
{
    /** An element or scene id: 03, 03c, T1, 100, 01emt-yard. Unique within a file. */
    public const string ID = '[A-Za-z0-9]+(-[A-Za-z0-9]+)*';
    public const string KEY = '[a-z0-9][a-z0-9._-]*';
    public const string CUE = "[A-Z][A-Z0-9 .'-]*";
    public const string MOVE = '(hold|push-in|pull-out|pan-left|pan-right|tilt-up|tilt-down)(/(slow|med|fast))?';
    public const string AT = '[0-9]+:[0-9]{2}(\.[0-9]+)?';
    /** A source key: R4, L1, wp-fdm-school. */
    public const string SRC = '[A-Za-z0-9][A-Za-z0-9._-]*';
    /** A picture key, optionally a region of it: enroll-1917#xywh=percent:3.5,52.7,13,4.3. */
    public const string IMG = self::KEY.'(#[a-z]+=[^\s#]+)?';
    /** A date as precise as known: 2019, 2019-11, 2019-11-23. */
    public const string DATE = '[0-9]{4}(-[0-9]{2}(-[0-9]{2})?)?';
    /** Who is in the shot and how each stands: JESS:standing@0.3 (the vocabulary's stage=). */
    public const string STAGE = '(none|[A-Z][A-Z0-9._-]*:[a-z][a-z-]*@(0(\.[0-9]+)?|1(\.0+)?)( [A-Z][A-Z0-9._-]*:[a-z][a-z-]*@(0(\.[0-9]+)?|1(\.0+)?))*)';
}
