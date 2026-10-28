<?php

namespace App\Services\Ai;

use InvalidArgumentException;

class GradeTenMathematicsContent
{
    /** @return array<int, list<array<string, string>>> */
    public static function curriculum(): array
    {
        $geometry = 'Measurement and Geometry';
        $algebra = 'Number and Algebra';
        $data = 'Data and Probability';

        return [
            1 => [
                self::module('sine-side', 'Law of Sines: Finding Missing Sides', '1', $geometry,
                    'Match opposite sides and angles and use a known opposite pair to find a missing side in an oblique triangle.',
                    'An oblique triangle has no right angle. Label side a opposite angle A, side b opposite B, and side c opposite C. The law of sines states a/sin A = b/sin B = c/sin C. The ratios compare a length with the sine of its opposite angle; adjacent sides do not form the required pair. AAS and ASA information determine a triangle after finding the third angle from A + B + C = 180°. Keep the calculator in degree mode and retain extra digits until the last step.',
                    '1. Draw and label the triangle.\n2. Find the missing angle if two angles are known.\n3. Write two ratios with a complete known pair.\n4. Rearrange, substitute, and round once.\n5. Check that the larger angle faces the longer side.',
                    'Do not pair a side with an angle beside it. Do not use degrees directly as sine values. A result with the longest side opposite the smallest angle needs checking.'),
                self::module('sine-ambiguous', 'Law of Sines: Angles and the Ambiguous SSA Case', '1', $geometry,
                    'Use inverse sine and test whether SSA data produce zero, one, or two valid triangles.',
                    'SSA gives two sides and an angle that is not between them. From a/sin A = b/sin B, calculate sin B = b sin A/a. If this value exceeds 1, no triangle exists. Otherwise the calculator returns B₁ = arcsin(value), but B₂ = 180° − B₁ has the same sine. Test both against A + B < 180°. For acute A, the height h = b sin A helps classify cases: a < h gives none; a = h gives one right triangle; h < a < b gives two; a ≥ b gives one. Obtuse A needs separate angle-sum checking.',
                    '1. Compute b sin A/a.\n2. Reject values outside [0, 1].\n3. Find B₁ and its supplement B₂.\n4. Keep only angles leaving a positive third angle.\n5. State the number of valid triangles before finding remaining sides.',
                    'Inverse sine alone does not settle SSA. A supplementary angle is valid only when the sum with A is less than 180°.'),
                self::module('cosine-side', 'Law of Cosines: Finding a Side from SAS', '2', $geometry,
                    'Find a missing side using two sides and their included angle.',
                    'The law of cosines extends the Pythagorean theorem to oblique triangles: c² = a² + b² − 2ab cos C. Angle C must lie between the two known sides a and b. When C = 90°, cos C = 0 and the rule becomes c² = a² + b². An acute included angle gives a shorter opposite side than the right-angle case; an obtuse angle gives a longer side. The equation first gives a squared length, so take the positive square root. Lengths must satisfy the triangle inequality.',
                    '1. Mark the included angle.\n2. Substitute into c² = a² + b² − 2ab cos C.\n3. Evaluate the cosine in degrees.\n4. Take the positive square root.\n5. Check |a − b| < c < a + b.',
                    'Do not omit the factor 2, use a non-included angle, or report c² as the side length.'),
                self::module('cosine-angle', 'Law of Cosines: Finding Angles from SSS', '2', $geometry,
                    'Rearrange the cosine rule to determine an angle from three side lengths.',
                    'When all three sides are known, isolate cos C = (a² + b² − c²)/(2ab), where c is opposite the requested angle. Apply inverse cosine, not ordinary cosine, to recover C. The longest side faces the largest angle. A valid cosine lies between −1 and 1; a value outside this interval may indicate impossible side lengths or an arithmetic error. Classify an angle as acute, right, or obtuse by comparing c² with a² + b², but use the inverse cosine for its numerical measure.',
                    '1. Verify the three sides can form a triangle.\n2. Identify the side opposite the angle.\n3. Compute the numerator and denominator separately.\n4. Use arccos in degree mode.\n5. Check the angle against the relative side lengths.',
                    'Subtract the square of the opposite side, not an arbitrary side. The denominator is twice the product of the adjacent sides.'),
                self::module('coordinates', 'Locating Points on the Cartesian Plane', '3', $geometry,
                    'Read ordered pairs and distinguish the four quadrants, coordinate axes, and the origin.',
                    'A point (x, y) records horizontal displacement first and vertical displacement second. Start at the origin (0, 0), move right for positive x or left for negative x, and then move up for positive y or down for negative y. Quadrants I, II, III, IV have signs (+,+), (−,+), (−,−), (+,−). A point with y = 0 lies on the x-axis and a point with x = 0 lies on the y-axis. Points on an axis do not belong to a quadrant. A coordinate describes position rather than distance alone.',
                    '1. Read x before y.\n2. Locate the horizontal displacement.\n3. Locate the vertical displacement.\n4. Identify the quadrant using the signs, or name the axis when a coordinate is zero.\n5. Read the plotted point back as an ordered pair.',
                    'Interchanging x and y generally changes the point. Negative coordinates describe direction, and an axis point has no quadrant.'),
                self::module('translation', 'Translations Using Coordinate Rules', '3', $geometry,
                    'Translate points and figures using a displacement vector and recover the inverse translation.',
                    'A translation slides every point the same distance in the same direction. The rule (x, y) → (x + h, y + k) moves a point h units horizontally and k units vertically. Positive h moves right; negative h moves left. Positive k moves up; negative k moves down. A translation preserves lengths, angle measures, orientation, and shape. Translate each vertex using the same rule, then join corresponding vertices in the same order. The inverse translation uses (−h, −k).',
                    '1. Express the movement as (h, k).\n2. Add h to every x-coordinate and k to every y-coordinate.\n3. Label image points with primes.\n4. Check that all displacement vectors are equal.\n5. Undo the slide to verify one vertex.',
                    'Do not multiply coordinates or change only one vertex. A slide does not reflect or rotate a figure.'),
                self::module('reflection', 'Reflections Across Axes and Diagonal Lines', '3', $geometry,
                    'Apply coordinate reflection rules and verify equal perpendicular distances from the mirror line.',
                    'A reflection creates a mirror image. Across the x-axis, (x, y) → (x, −y); across the y-axis, (x, y) → (−x, y). Across y = x, swap coordinates: (x, y) → (y, x). Across y = −x, swap and negate: (x, y) → (−y, −x). The mirror line is the perpendicular bisector of a segment joining a point and its image. Reflections preserve lengths and angles but reverse orientation. Points already on the mirror line remain fixed.',
                    '1. Name the mirror line.\n2. Choose its coordinate rule.\n3. Apply the rule to every vertex.\n4. Check an image by reflecting it again: the original point should return.\n5. Identify any fixed points.',
                    'Reflecting across the x-axis changes y, not x. Swapping coordinates is different from negating both coordinates.'),
                self::module('rotation', 'Rotations About the Origin', '3', $geometry,
                    'Rotate points through 90°, 180°, and 270° and distinguish clockwise from counterclockwise motion.',
                    'A rotation turns a figure around a fixed center. About the origin, 90° counterclockwise sends (x, y) to (−y, x), 180° sends it to (−x, −y), and 270° counterclockwise sends it to (y, −x). A 90° clockwise turn is the same as 270° counterclockwise. Rotations preserve the distance from the origin, all side lengths, and angle measures. The order of coordinates and the sign changes both matter. Sketching the direction of the turn helps avoid treating a rotation as a reflection.',
                    '1. Identify the center and direction.\n2. Convert clockwise angles if useful.\n3. Apply the correct rule.\n4. Confirm the image lies in the expected direction.\n5. Check that x² + y² is unchanged.',
                    'A clockwise turn uses a different 90° rule. These rules apply about the origin; another center requires translating to and from that center.'),
                self::module('bearings', 'Bearings and Oblique-Triangle Applications', '4', $geometry,
                    'Convert compass bearings into triangle angles and select the sine or cosine rule for a navigation problem.',
                    'A three-figure bearing is measured clockwise from north: 000° is north, 090° east, 180° south, and 270° west. Draw parallel north lines at observation points. The difference between bearings from a common starting point gives the included angle when it is at most 180°; use the smaller separation otherwise. Distances along two routes and the included angle form an SAS triangle, so the cosine rule finds the separation of their endpoints. If a side-angle opposite pair is known, the sine rule may be more direct. A bearing itself is not automatically an interior angle.',
                    '1. Draw north lines and both paths.\n2. Convert bearings to the interior angle.\n3. Label known distances.\n4. Choose SAS/SSS for the cosine rule or a known opposite pair for the sine rule.\n5. Interpret the result with distance units.',
                    'Do not add two bearings indiscriminately or use a reflex angle as an interior triangle angle.'),
                self::module('quadratic-sign', 'Quadratic Inequalities on a Number Line', '5–6', $algebra,
                    'Use zeros and a sign chart to locate intervals where a quadratic is positive or negative.',
                    'A quadratic inequality asks where an expression is above, below, or on zero. For f(x) = (x − r)(x − s), with r < s and positive leading coefficient, f is positive outside the two roots and negative between them. Mark r and s on a number line, choose a test point in each interval, and determine the product sign. Strict inequalities use open endpoints; ≤ or ≥ include zeros. A negative leading coefficient reverses the sign pattern. The roots split intervals; they are not the complete solution.',
                    '1. Move every term to one side.\n2. Factor or find roots.\n3. Mark critical values.\n4. Test each interval.\n5. Select intervals matching the sign and decide which endpoints are included.',
                    'Do not assume every quadratic is negative between roots without checking its leading coefficient. A strict inequality excludes the roots.'),
                self::module('quadratic-interval', 'Solving Quadratic Inequalities in Interval Notation', '5–6', $algebra,
                    'Solve factored quadratic inequalities and write interval and set-builder solutions with correct endpoints.',
                    'Interval notation describes entire ranges of real numbers. Parentheses exclude an endpoint and brackets include it. For (x − r)(x − s) ≤ 0 with r < s, the solution is [r, s]. For a positive leading coefficient and ≥ 0, the solution is (−∞, r] ∪ [s, ∞). Infinity always uses a parenthesis because it is not a real endpoint. The union symbol joins separated intervals; it does not require a number to belong to both. Use a sign chart even when factoring is straightforward.',
                    '1. Rewrite the inequality with zero on one side.\n2. Find ordered roots.\n3. Determine the sign on each interval.\n4. Include roots only for non-strict inequalities.\n5. Translate the selected number-line regions into intervals.',
                    'Writing r ≤ x ≤ s for an outside region is incorrect. Avoid brackets beside infinity.'),
                self::module('quadratic-model', 'Modelling Constraints with Quadratic Inequalities', '5–6', $algebra,
                    'Build a quadratic inequality from a rectangular area constraint and apply the physical domain.',
                    'A model connects a mathematical expression to a real restriction. A rectangle with width x and length x + d has area x(x + d). If the area must be at most A, write x² + dx − A ≤ 0. Solve the algebraic inequality, then intersect its solution with the physical condition x > 0. Negative roots can help locate the interval even though negative lengths are not allowed. Explain whether a boundary value is allowed by the wording: at most includes equality, while less than does not.',
                    '1. Define the unknown and its units.\n2. Translate the area condition.\n3. Solve the quadratic inequality.\n4. Intersect with x > 0.\n5. Test an allowed width and state what the upper bound means.',
                    'Do not report a negative width just because it is in the algebraic interval. Keep area units separate from length units.'),
                self::module('quadratic-region', 'Quadratic Inequalities in Two Variables', '5–6', $algebra,
                    'Test ordered pairs and describe the region above or below a parabolic boundary.',
                    'An inequality such as y ≥ x² + c represents infinitely many ordered pairs. First draw the parabola y = x² + c. Use a solid boundary for ≥ or ≤ and a dashed boundary for > or <. Shade above the curve for y > f(x) and below for y < f(x). An ordered pair is a solution precisely when substitution makes the original inequality true. A point on the curve is included only for a non-strict inequality. The graph is a region of the plane, rather than a collection of roots on a number line.',
                    '1. Replace the inequality by equality to draw the boundary.\n2. Choose solid or dashed.\n3. Test a convenient point not on the boundary.\n4. Shade the correct side.\n5. Check other ordered pairs by substitution.',
                    'An upward-opening parabola does not automatically mean shade inside it. Read the direction of the inequality and test y against f(x).'),
                self::module('linear-region', 'Regions Defined by Linear and Quadratic Boundaries', '7', $algebra,
                    'Decide whether a point satisfies a linear region and compare boundary inclusion with a quadratic region.',
                    'Both a line and a parabola can bound a solution region. For y ≤ mx + b, points on or below the line satisfy the inequality; for y > x² + c, points strictly above the parabola satisfy it. To test a point, evaluate the right side at its x-coordinate and compare its actual y-coordinate. If two inequalities must hold together, the solution is the overlap of their shaded regions. Boundary style follows the inequality symbol rather than the shape of the graph.',
                    '1. Isolate y where possible.\n2. Draw each equality boundary.\n3. Test the requested point in the original inequality.\n4. Include equality only when permitted.\n5. For a system, keep only points satisfying every condition.',
                    'When dividing an inequality by a negative number, reverse the inequality sign. A point satisfying one condition may fail a second condition.'),
                self::module('absolute-equation', 'Absolute Value Equations and Distance', '7', $algebra,
                    'Solve |x − h| = r as a distance statement and express the complete solution set.',
                    'Absolute value measures distance from zero, so |x − h| is the distance between x and h. If r > 0, the equation |x − h| = r has two solutions, h − r and h + r. If r = 0 there is one solution, h; if r < 0 there is no real solution. For |ax + b| = r, isolate the absolute value, then solve ax + b = r and ax + b = −r. On a number line the solutions sit symmetrically around the center.',
                    '1. Isolate the absolute-value expression.\n2. Check that its required value is nonnegative.\n3. Write both signed equations.\n4. Solve each.\n5. Substitute both results into the original equation.',
                    'Do not discard the negative branch or assume |x − h| = x − h for every x.'),
                self::module('absolute-inequality', 'Absolute Value Inequalities and Number-Line Graphs', '8', $algebra,
                    'Distinguish inside and outside distance regions and use endpoints correctly.',
                    'For r > 0, |x − h| < r means the distance from h is less than r, giving h − r < x < h + r. A less-than statement describes an inside interval. In contrast, |x − h| > r gives x < h − r or x > h + r, an outside union. Non-strict signs include endpoints. A negative value on the right must be interpreted using the fact that absolute values are never negative; do not apply the positive-radius template blindly.',
                    '1. Isolate the absolute value.\n2. Identify the center and radius.\n3. Choose inside (less than) or outside (greater than).\n4. Solve and mark open or closed endpoints.\n5. Check one inside and one outside test point.',
                    'Use “and” for an inside interval and “or” for an outside union. Do not turn |x − h| > r into a single bounded interval.'),
                self::module('position', 'Quartiles, Deciles, and Percentiles', '8–9', $data,
                    'Locate measures of position in ordered ungrouped data using an explicitly stated position convention.',
                    'Measures of position describe where a value lies in an ordered data set. Quartiles divide the data into four parts, deciles into ten, and percentiles into one hundred. Sort the values before computing a position. This module uses L = p(n + 1), with p = k/4, k/10, or k/100; interpolate between neighboring ordered values when L is fractional and lies within the data positions. Different textbooks use different conventions, so name the method. For the evenly spaced practice sets of 19 observations, Q₁ and Q₃ are the fifth and fifteenth values, while P₉₀ is the eighteenth.',
                    '1. Sort the observations and count n.\n2. Convert the requested measure to p.\n3. Calculate L = p(n + 1).\n4. Read or interpolate the ordered values at that position.\n5. Explain the requested location in the data.',
                    'A percentile is a value, not the percent of the total sum. Do not confuse a position index with the observation stored there.'),
                self::module('plots', 'Box Plots and Cumulative Frequency Displays', '9', $data,
                    'Read a five-number summary and compute cumulative frequencies for histograms and polygons.',
                    'A box plot summarizes minimum, Q₁, median, Q₃, and maximum. The box covers the middle 50% of observations, and the median divides that box by rank rather than necessarily by equal physical length. In a standard plot without flagged outliers, whiskers reach the extremes; in an outlier-marking convention, they end at the most extreme non-outliers. A cumulative frequency gives the running total through a category or boundary. Plot upper class boundaries against cumulative frequencies to draw a less-than cumulative polygon; heights cannot decrease as the boundary increases.',
                    '1. Identify whether the display shows individual or cumulative frequencies.\n2. Add frequencies through the requested class.\n3. Read median and quartiles from the box.\n4. Compare spread as well as center.\n5. State the convention used for whiskers.',
                    'Do not add cumulative frequencies again. Equal lengths on a box plot need not contain equal numbers of observations unless the segments correspond to quartiles.'),
                self::module('outliers', 'Interquartile Range and the 1.5-IQR Outlier Rule', '9', $data,
                    'Calculate IQR and lower and upper fences, then identify observations outside them.',
                    'The interquartile range IQR = Q₃ − Q₁ measures the spread of the middle half of the data. The common outlier fences are Q₁ − 1.5 IQR and Q₃ + 1.5 IQR. An observation strictly below the lower fence or strictly above the upper fence is flagged as a possible outlier. A value exactly on a fence is not outside it. An outlier may be a valid unusual observation, a recording mistake, or a sign of a different subgroup; the calculation alone does not justify deleting it.',
                    '1. Find Q₁ and Q₃ using the declared convention.\n2. Subtract to obtain IQR.\n3. Calculate both fences.\n4. Compare every observation with the fences.\n5. Investigate flagged values in their context.',
                    'Use IQR rather than the full range when computing fences. A fence is a cutoff, not necessarily an actual observation.'),
                self::module('percentile-rank', 'Percentile Rank and Conclusions from Data', '10', $data,
                    'Calculate a score’s percentile rank and explain what it does and does not say about performance.',
                    'A percentile rank compares a score with other scores. In this module use PR = 100(B + 0.5E)/N, where B counts scores below the target, E counts scores equal to it, and N is the number of scores. This midrank convention gives half weight to ties. A high percentile rank means a score is high relative to its reference group; it is not the percentage of test items answered correctly. Conclusions depend on who was measured and how the sample was selected. State the comparison group and the convention before interpreting the rank.',
                    '1. Identify the target score and reference group.\n2. Count scores below it and tied with it.\n3. Substitute in the midrank formula.\n4. Round as requested.\n5. Interpret relative standing without claiming causation.',
                    'Do not substitute the score itself for B. A 90th percentile rank does not necessarily mean 90% correct.'),
            ],
            2 => [
                self::module('rational-power', 'Rational Non-Integral Exponents', '1', $algebra,
                    'Convert between rational exponents and radicals and evaluate powers with appropriate real-number domains.',
                    'For positive a, a^(m/n) = (ⁿ√a)^m = ⁿ√(a^m). The denominator gives the root index and the numerator gives the power. A negative exponent means the reciprocal, so a^(−m/n) = 1/a^(m/n), with a ≠ 0. Even roots require a nonnegative radicand in real arithmetic; odd roots can accept negative radicands. For example, 27^(2/3) means square the cube root of 27, giving 9. Exponent rules remain useful when their domain conditions are respected.',
                    '1. Write the fraction in lowest terms.\n2. Take the denominator’s root.\n3. Apply the numerator’s power.\n4. Take a reciprocal if the exponent is negative.\n5. Check the real-number domain.',
                    'a^(1/n) means a root, not a divided by n. Do not assume an even root of a negative number is real.'),
                self::module('radical-simplify', 'Simplifying Radical Expressions', '1', $algebra,
                    'Extract perfect-square factors and express square roots in simplest radical form.',
                    'To simplify √N, factor N into a perfect square and a remaining factor with no square divisor. For nonnegative factors, √(ab) = √a √b. Thus √72 = √(36·2) = 6√2. Choose the largest square factor for efficiency, or extract smaller square factors repeatedly. A radical is simplified when its radicand has no removable perfect-square factor. For variables, √(x²) = |x| in general; replacing it by x needs the assumption x ≥ 0.',
                    '1. Factor the radicand.\n2. Identify perfect-square factors.\n3. Take their square roots outside.\n4. Leave the square-free factor inside.\n5. Square the simplified result to check it.',
                    '√(a + b) is generally not √a + √b. The principal square root is nonnegative.'),
                self::module('radical-add', 'Adding and Subtracting Like Radicals', '2', $algebra,
                    'Simplify radicals first and combine only terms with the same radical part.',
                    'Radical terms are like terms when they share the same root index and the same simplified radicand. For example, 3√5 + 2√5 = 5√5, but √3 + √5 cannot be combined into a single like term. Expressions that look unlike can become like after simplification: √20 + √45 = 2√5 + 3√5 = 5√5. Add or subtract the coefficients while keeping the common radical part. Distribute negative signs before combining.',
                    '1. Simplify every radical separately.\n2. Group terms with the same radical part.\n3. Add or subtract coefficients.\n4. Retain any unlike radical terms.\n5. Use an approximate calculation to check the magnitude.',
                    'Do not add the radicands. √a + √b is not √(a + b), and coefficients outside the root are not part of the radicand.'),
                self::module('radical-product', 'Multiplying Radical Expressions', '2', $algebra,
                    'Multiply coefficients and radicands, then simplify the product.',
                    'For nonnegative a and b, √a·√b = √(ab). Multiply numerical coefficients separately from the radicals, then extract perfect-square factors. For instance, (2√3)(5√6) = 10√18 = 30√2. Binomial products require the distributive law: multiply every term in the first factor by every term in the second. Conjugates follow the difference-of-squares rule, (u + v)(u − v) = u² − v². Domain restrictions still apply to real roots.',
                    '1. Multiply the outside coefficients.\n2. Multiply the radicands.\n3. Simplify the new radical.\n4. For sums, distribute each term.\n5. Check the result numerically when useful.',
                    'Do not multiply only the first terms of binomials. A product rule for radicals does not give an addition rule.'),
                self::module('rationalize', 'Rationalizing Radical Denominators', '2', $algebra,
                    'Remove a radical from a denominator using an equivalent fraction and explain conjugate multiplication.',
                    'Rationalizing changes the form of a fraction without changing its value. For a single square-root denominator, multiply numerator and denominator by that square root: a/√b = a√b/b, with b > 0. If the denominator is u + √v, use its conjugate u − √v so the product is u² − v. The factor multiplied into the numerator must also be multiplied into the denominator. Simplify common numerical factors only after the multiplication is correct.',
                    '1. Identify the radical denominator.\n2. Select the same radical or the conjugate.\n3. Multiply both numerator and denominator.\n4. Simplify the denominator and reduce factors.\n5. Check that the original denominator is not zero.',
                    'Multiplying the denominator alone changes the fraction. Do not cancel terms across addition.'),
                self::module('discriminant', 'Calculating the Discriminant', '3–4', $algebra,
                    'Identify a, b, and c in standard form and calculate b² − 4ac correctly.',
                    'For ax² + bx + c = 0 with a ≠ 0, the discriminant is D = b² − 4ac. It is the expression under the square root in the quadratic formula. Put the equation in standard form before reading coefficients; missing terms have coefficient zero. Parenthesize negative coefficients: if b = −5, then b² = (−5)² = 25. A calculated discriminant is a property of the quadratic, not the value of x. Its sign controls how many real roots can occur.',
                    '1. Move all terms to one side.\n2. List a, b, and c with signs.\n3. Square b.\n4. Calculate 4ac and subtract.\n5. Check the sign and interpret it in the next step.',
                    'Do not read c from the other side of an unnormalized equation. Distinguish (−b)² from −b².'),
                self::module('root-nature', 'Nature of the Roots of a Quadratic Equation', '3–4', $algebra,
                    'Classify roots using the sign and perfect-square status of the discriminant.',
                    'The quadratic formula is x = (−b ± √D)/(2a). If D > 0, there are two distinct real roots; if D = 0, there is one repeated real root; if D < 0, there are no real roots. For integer coefficients, a positive perfect-square D gives rational roots, while a positive non-square D gives irrational roots. “No real roots” does not mean a polynomial has no roots in the complex-number system. The graph touches the x-axis for D = 0 and crosses it twice for D > 0.',
                    '1. Calculate D.\n2. Decide whether D is negative, zero, or positive.\n3. If positive and coefficients are integers, test whether D is a perfect square.\n4. State both the number and type of roots.\n5. Relate the result to x-intercepts.',
                    'A positive discriminant need not give integer roots. A repeated root is one real value with multiplicity two.'),
                self::module('quadratic-table', 'Quadratic Functions from Tables of Values', '3–4', $algebra,
                    'Use equal x-steps and constant second differences to determine a quadratic rule.',
                    'A quadratic function has the form f(x) = ax² + bx + c, a ≠ 0. For equally spaced x-values with step 1, constant second differences equal 2a. The value f(0) gives c directly. Once a and c are known, substitute another table pair to determine b. Constant first differences indicate a linear pattern, not a quadratic one. If the x-step is h, the second difference is 2ah²; using 2a without checking the step gives the wrong coefficient.',
                    '1. Confirm equal x-spacing.\n2. Compute first and second differences.\n3. Use second difference = 2a for unit steps.\n4. Read c from f(0) and solve for b.\n5. Verify every table pair in the proposed rule.',
                    'Constant second differences require equal x-steps. Three points determine a quadratic candidate, but additional points are valuable checks.'),
                self::module('quadratic-graph', 'Quadratic Functions from Their Graphs', '3–4', $algebra,
                    'Use a vertex and a second point to determine the equation in vertex form.',
                    'Vertex form f(x) = a(x − h)² + k makes the turning point (h, k) visible. The axis of symmetry is x = h. If a > 0 the parabola opens upward and k is a minimum; if a < 0 it opens downward and k is a maximum. Substitute a nonvertex point to solve for a. The horizontal sign is reversed inside the bracket: (x − 3)² has h = 3, not −3. A graph must give enough scale information to determine the coefficient.',
                    '1. Read the vertex (h, k).\n2. Write f(x) = a(x − h)² + k.\n3. Substitute another point.\n4. Solve for a.\n5. Check the opening direction and symmetry.',
                    'Do not take the coefficient a from the vertex alone. The sign inside x − h differs from the sign of the vertex coordinate.'),
                self::module('quadratic-zeros', 'Quadratic Functions from Zeros', '3–4', $algebra,
                    'Construct f(x) = a(x − r)(x − s) from zeros and determine its scale from another point.',
                    'If r and s are zeros, the factor theorem gives f(x) = a(x − r)(x − s), with a ≠ 0. The zeros alone do not determine a unique function because different nonzero a-values produce the same x-intercepts. A third condition, such as the y-intercept, determines a. The axis lies halfway between distinct roots: x = (r + s)/2. Expand only after the factored form is correct. A zero at x = 0 makes the y-intercept zero, so another nonzero x-value is needed to find a.',
                    '1. Turn each zero into a factor.\n2. Include an unknown multiplier a.\n3. Substitute a known nonzero function value.\n4. Solve for a.\n5. Check both roots and the extra point.',
                    'Zeros r and s give factors x − r and x − s. Do not assume a = 1 unless the function is stated to be monic.'),
                self::module('biquadratic', 'Equations Reducible to Quadratic Form', '3–4', $algebra,
                    'Use a substitution to solve a biquadratic equation and convert back to all real x-values.',
                    'An equation involving x⁴, x², and a constant can become quadratic by setting u = x². For example, x⁴ − 5x² + 4 = 0 becomes u² − 5u + 4 = 0, so u = 1 or 4. Convert back: x² = 1 gives x = ±1 and x² = 4 gives x = ±2. Because u = x² ≥ 0 for real x, a negative u-solution contributes no real x-values. A substitution is temporary and its domain restriction must be kept.',
                    '1. Identify the repeated expression.\n2. Let u equal that expression.\n3. Solve the quadratic in u.\n4. Substitute back and solve every resulting equation.\n5. Check all candidates in the original equation.',
                    'Do not stop at values of u. Taking a square root generally produces both positive and negative x-values.'),
                self::module('quadratic-application', 'Applications of Quadratic Functions', '5', $algebra,
                    'Interpret a maximum or minimum in a quadratic model and apply context restrictions.',
                    'Quadratic models describe turning behavior such as maximum area, revenue under a simple price model, or projectile height under stated assumptions. In f(x) = a(x − h)² + k, the extremum occurs at x = h and has value k. In standard form, h = −b/(2a), then k = f(h). The input and output have different meanings and units. A negative leading coefficient gives a maximum; a positive one gives a minimum. Restrict the input to values that make sense in the situation.',
                    '1. Define input and output.\n2. Find the vertex.\n3. Decide maximum or minimum from a.\n4. Check whether the vertex lies in the allowed domain.\n5. Interpret both coordinates with units.',
                    'The x-coordinate of the vertex is not the maximum output. A model may be valid only over a limited input range.'),
                self::module('radical-linear', 'Radical Equations Reducible to Linear Equations', '6', $algebra,
                    'Isolate a square root, square both sides, and verify the resulting linear-equation candidate.',
                    'A radical equation contains an unknown under a root sign. To solve √(x + c) = k, first require x + c ≥ 0 and k ≥ 0, then square both sides to obtain x + c = k². Squaring is not a reversible operation for arbitrary signs: it can introduce a candidate that fails the original equation. For a square root plus a constant, isolate the radical before squaring so that no cross term is missed. Substitution into the original equation is the final acceptance test.',
                    '1. Isolate the root.\n2. Record real-domain and nonnegative-side restrictions.\n3. Square both sides.\n4. Solve the resulting equation.\n5. Substitute the candidate into the original equation.',
                    '√(x + c) is not √x + √c. Squaring a sum requires all cross terms unless the radical has been isolated.'),
                self::module('radical-extraneous', 'Radical Equations with Extraneous Candidates', '6', $algebra,
                    'Solve a radical equation leading to a quadratic and reject candidates that fail sign or substitution checks.',
                    'When a variable also appears outside the radical, squaring may create a quadratic equation. For √(x + c) = x − d, the right side must satisfy x ≥ d, while the radicand must be nonnegative. Squaring gives x + c = (x − d)². Factor or use the quadratic formula, then test every candidate in the original equation. A candidate can satisfy the squared equation yet make x − d negative, which cannot equal the principal square root. Such a value is extraneous.',
                    '1. Isolate the radical and record sign restrictions.\n2. Square carefully using the binomial square.\n3. Solve the resulting quadratic.\n4. Reject candidates outside the restrictions.\n5. Check remaining values in the unsquared equation.',
                    'A root of the squared equation is only a candidate. Never skip verification after squaring.'),
                self::module('circle-expand', 'Circle Equations: Center-Radius and General Forms', '6', $algebra,
                    'Expand a center-radius equation and identify its general-form coefficients.',
                    'A circle with center (h, k) and radius r > 0 has equation (x − h)² + (y − k)² = r². Expanding gives x² + y² − 2hx − 2ky + h² + k² − r² = 0. Thus the linear coefficients are D = −2h and E = −2k, while F = h² + k² − r². A circle in this form has equal coefficients of x² and y² and no xy term. General form hides the center, but completing the square reveals it again.',
                    '1. Expand each squared binomial.\n2. Collect x and y terms.\n3. Move r² to the left.\n4. Combine constants.\n5. Confirm that reversing the process recovers the original circle.',
                    'The middle term in (x − h)² is −2hx. Do not forget to subtract r² in the constant term.'),
                self::module('circle-center', 'Finding a Circle’s Center and Radius', '7–8', $algebra,
                    'Read center-radius form and complete squares in general form to recover the center and radius.',
                    'From (x − h)² + (y − k)² = r², read center (h, k) and take the positive square root of the right side for r. In x² + y² + Dx + Ey + F = 0, the center is (−D/2, −E/2) and r² = (D/2)² + (E/2)² − F. Completing the square explains those formulas: add (D/2)² and (E/2)² to both sides. A positive r² gives a real circle; zero gives a single point, and a negative value gives no real circle.',
                    '1. Group x and y terms.\n2. Move the constant.\n3. Complete both squares, balancing both sides.\n4. Read the center with the correct signs.\n5. Take the square root to obtain the radius.',
                    'The right side is radius squared, not radius. Keep both sides balanced when completing the square.'),
                self::module('circle-graph', 'Sketching and Testing Points on a Circle', '7–8', $algebra,
                    'Plot a circle from its center and radius and classify a point as inside, on, or outside.',
                    'To sketch a circle, mark its center and move r units right, left, up, and down to locate four reference points. Use equal scales on the axes so that the sketch does not look like an ellipse. For a point (x, y), calculate d² = (x − h)² + (y − k)². Compare with r²: smaller means inside, equal means on, and larger means outside. Squared distances avoid unnecessary square roots and preserve the comparison because both distances are nonnegative.',
                    '1. Read the center and radius.\n2. Plot four axial reference points.\n3. Sketch a smooth circle through them.\n4. Substitute any test point using squared distance.\n5. Compare d² with r².',
                    'A point on the circle must satisfy equality. Keep the same unit scale on both axes.'),
                self::module('circle-diameter', 'Circle Equations from Diameter Endpoints', '9–10', $algebra,
                    'Use the midpoint of a diameter as the center and half its length as the radius.',
                    'If A(x₁, y₁) and B(x₂, y₂) are endpoints of a diameter, the center is their midpoint ((x₁ + x₂)/2, (y₁ + y₂)/2). The radius is half the distance AB, so r² = ((x₂ − x₁)² + (y₂ − y₁)²)/4. Write the center-radius equation from those values. The given points are opposite points on the circle, not the center and a point on it. For a horizontal diameter, the midpoint has the same y-coordinate as both endpoints.',
                    '1. Average the x- and y-coordinates to find the center.\n2. Calculate diameter squared.\n3. Divide by 4 to obtain radius squared.\n4. Write the circle equation.\n5. Substitute both endpoints to verify.',
                    'Dividing diameter squared by 2 is incorrect; radius squared is diameter squared divided by 4.'),
                self::module('circle-condition', 'Circle Equations from a Center and a Point', '9–10', $algebra,
                    'Determine radius squared from a point on a circle and construct its equation.',
                    'A center and one point on the circle determine a unique circle. If the center is (h, k) and P is (u, v), then r² = (u − h)² + (v − k)². The equation is (x − h)² + (y − k)² = r². The point must differ from the center for a positive radius. Other conditions, such as tangency to an axis, can also supply the radius: the radius equals the perpendicular distance from the center to that tangent line.',
                    '1. Identify which coordinates describe the center.\n2. Calculate squared displacement to the given point.\n3. Use the sum as r².\n4. Write center-radius form.\n5. Verify the point by substitution.',
                    'Do not use the point’s distance from the origin unless the center is the origin. Preserve the signs inside the squared terms.'),
                self::module('coordinate-geometry', 'Geometric Figures on the Cartesian Plane', '9–10', $algebra,
                    'Use distance and midpoint formulas to solve geometric problems involving points and segments.',
                    'Coordinate geometry expresses geometric relationships using algebra. The distance between two points is √((x₂ − x₁)² + (y₂ − y₁)²), derived by forming a right triangle from horizontal and vertical differences. The midpoint averages corresponding coordinates. Compare squared lengths when checking equal sides to avoid unnecessary rounding. A 3–4–5 displacement triangle gives an exact distance, making it useful for checking scale and direction. Distances are nonnegative, while displacements may have signs.',
                    '1. Label the coordinates consistently.\n2. Calculate horizontal and vertical differences.\n3. Square and add for distance, or average coordinates for midpoint.\n4. Simplify before rounding.\n5. Interpret the segment in the figure.',
                    'Do not square the sum of coordinate differences instead of adding their squares. A midpoint uses sums, whereas distance uses differences.'),
            ],
            3 => [
                self::module('statistical-report', 'Evaluating Statistical Claims and Displays', '1', $data,
                    'Check a numerical claim against displayed counts, totals, and the population being described.',
                    'A statistical report connects a claim with evidence. Check what was measured, who was included, how the sample was chosen, and whether the displayed numbers support the wording. A proportion is the relevant count divided by the total; percentages need a clear denominator. A graph can distort impressions through a shortened axis, unequal intervals, or omitted categories. Even a correct sample percentage does not establish a cause or justify generalizing beyond a representative population. Separate the numerical calculation from the strength of the conclusion.',
                    '1. Restate the claim precisely.\n2. Identify the displayed numerator and denominator.\n3. Recalculate the statistic.\n4. Inspect labels, scales, and sampling.\n5. State a conclusion limited to the evidence.',
                    'A larger bar does not prove causation. Never report a percentage without identifying its denominator.'),
                self::module('sampling', 'Representative Data and Responsible Conclusions', '1', $data,
                    'Distinguish a sample from its population and evaluate whether the sampling method supports a claim.',
                    'A population is the full group of interest; a sample is the part actually observed. A representative sample reflects relevant features of the population and reduces selection bias. Asking only volunteers from one club may overrepresent their preferences. A larger sample does not automatically fix a biased selection process. Compare the sampling frame with the stated population and identify missing groups. Numerical summaries must also be accurate: a school-wide claim based on a classroom report needs both correct arithmetic and a defensible sampling design.',
                    '1. Name the population and sample.\n2. Identify how participants were selected.\n3. Look for excluded or overrepresented groups.\n4. Recalculate the sample proportion.\n5. Limit conclusions when the sample is not representative.',
                    'Random selection differs from merely choosing whoever is easiest to reach. A sample result is not automatically a population fact.'),
                self::module('exclusive', 'Mutually Exclusive Events', '1', $data,
                    'Recognize disjoint events and calculate the probability of either event occurring.',
                    'Events are mutually exclusive when they cannot occur together in a single trial, so P(A ∩ B) = 0. The addition rule reduces to P(A ∪ B) = P(A) + P(B). For example, one drawn numbered card cannot show two different numbers at the same time. Mutually exclusive does not mean independent: if one of two nonempty disjoint events occurs, the other becomes impossible. Define the experiment clearly before deciding whether overlap exists.',
                    '1. Describe one trial and its sample space.\n2. Check whether the two events can happen together.\n3. If disjoint, add favorable counts.\n4. Divide by the total equally likely outcomes.\n5. Confirm the probability is between 0 and 1.',
                    'Do not call two events disjoint merely because their labels differ. Check whether their outcome sets overlap.'),
                self::module('union', 'Non-Mutually Exclusive Events: Union and Intersection', '2–3', $data,
                    'Use inclusion-exclusion to calculate a union without double-counting the intersection.',
                    'The union A ∪ B means A or B or both. The intersection A ∩ B means both. Adding n(A) and n(B) counts the overlap twice, so n(A ∪ B) = n(A) + n(B) − n(A ∩ B). Divide counts by the common total to obtain probabilities. A Venn diagram separates A only, B only, both, and neither. These four regions must sum to the total. State whether “or” is inclusive; in standard probability it includes both.',
                    '1. Record A, B, and the overlap.\n2. Subtract the overlap once after adding the event counts.\n3. Divide by the sample-space count.\n4. Check the Venn regions are nonnegative.\n5. Distinguish union from intersection in words.',
                    'Adding the two event counts without subtraction overcounts members of both. Multiplication is not the general rule for a union.'),
                self::module('complement', 'Complementary Events', '2–3', $data,
                    'Find the probability of not A and use a complement when it simplifies a problem.',
                    'The complement Aᶜ contains all outcomes in the sample space that are not in A. The events A and Aᶜ are disjoint and exhaustive, so P(Aᶜ) = 1 − P(A). If a finite experiment has N equally likely outcomes and a are in A, the complement contains N − a. For “at least one” questions, the complement “none” can be easier to calculate, provided the full experiment and any independence assumptions are clear. A complement depends on the chosen sample space.',
                    '1. Define the original event.\n2. Describe its exact opposite within the sample space.\n3. Subtract its probability from 1, or its count from N.\n4. Simplify.\n5. Check the two probabilities sum to 1.',
                    'The complement of “at least one” is “none,” not “at most one.” Include every outcome outside the original event.'),
                self::module('independent', 'Independent Events and the Multiplication Rule', '2–3', $data,
                    'Calculate the probability of two independent outcomes and state why multiplication is justified.',
                    'Events A and B are independent when the occurrence of one does not change the probability of the other. Then P(A ∩ B) = P(A)P(B). Separate spins of a fair spinner and draws with replacement are common models when trials are actually independent. Independence is an assumption about the process, not a consequence of using two event names. A probability tree makes each stage visible and multiplies along a path. For a union, the addition rule still applies.',
                    '1. Identify the two stages.\n2. Explain why the second probability is unchanged.\n3. Express each probability as a fraction.\n4. Multiply for both events.\n5. Check the product cannot exceed either individual probability.',
                    'Do not multiply independent probabilities for “A or B.” Drawing without replacement usually changes the next probability.'),
                self::module('dependent', 'Dependent Events Without Replacement', '2–3', $data,
                    'Update counts after a draw and calculate an ordered joint probability.',
                    'Without replacement, the first selection changes the available outcomes. If a bag has r red and b blue counters, P(two red) = r/(r + b) · (r − 1)/(r + b − 1). The denominator and favorable count both change after a red first draw. Different ordered paths may lead to the same unordered event; add those disjoint path probabilities when the question allows either order. State whether replacement occurs before building the probability tree.',
                    '1. Write the initial favorable and total counts.\n2. Follow the first event.\n3. Remove the selected item from the correct category and total.\n4. Multiply probabilities along the ordered path.\n5. Add other paths only if required.',
                    'Do not keep the original denominator for the second draw without replacement. A red-then-blue path differs from blue-then-red.'),
                self::module('conditional', 'Conditional Probability from Contingency Tables', '2–3', $data,
                    'Restrict the sample space to a stated condition and calculate a conditional probability from counts.',
                    'A conditional probability P(A | B) asks for the probability of A among outcomes already known to belong to B. In a contingency table, use the count in A ∩ B as numerator and the total for B as denominator. Thus P(A | B) = n(A ∩ B)/n(B), provided n(B) > 0. A row or column condition changes the reference group. Reversing the condition generally changes the result: P(A | B) need not equal P(B | A). A Venn diagram can show the same restricted region.',
                    '1. Underline the “given” condition.\n2. Select its row, column, or Venn region as the new sample space.\n3. Count outcomes satisfying both conditions.\n4. Divide by the conditional total.\n5. Interpret the fraction in words.',
                    'Do not divide by the grand total after conditioning. Keep the order of A and B explicit.'),
                self::module('simple-compound', 'Comparing Simple and Compound Interest', '2–3', $algebra,
                    'Explain why simple interest grows by equal additions while compound interest grows by repeated multiplication.',
                    'For principal P, annual simple-interest rate r, and time t in years, I = Prt and A = P(1 + rt). Interest is always based on the original principal. Annual compound interest instead reinvests interest, giving A = P(1 + r)^t for a constant annual rate and no deposits or withdrawals. At one year the models agree; after that compound interest earns interest on earlier interest. Use r as a decimal and distinguish interest earned I from accumulated amount A.',
                    '1. Identify principal, rate, and time.\n2. Convert the rate to a decimal.\n3. State whether interest is reinvested.\n4. Calculate both accumulated amounts.\n5. Subtract principal if the question asks for interest alone.',
                    'An annual rate of 5% is 0.05, not 5. Principal plus interest is the amount, not the interest itself.'),
                self::module('repeated-interest', 'Compound Interest as Repeated Simple-Interest Steps', '4', $algebra,
                    'Build a period-by-period balance table and show how each period’s interest uses the new balance.',
                    'Compound growth can be built without memorizing a power formula. Start with A₀ = P. Each period earns interest rAₖ on the current amount, so Aₖ₊₁ = Aₖ + rAₖ = Aₖ(1 + r). Repeating produces P(1 + r), then P(1 + r)², and so on. A table should label the opening balance, interest earned, and closing balance. The rate and time step must refer to the same period. Rounding at every step can differ slightly from rounding once at the end; this module rounds the final answer unless told otherwise.',
                    '1. Write the opening balance.\n2. Multiply it by the periodic rate for interest.\n3. Add the interest to obtain the next balance.\n4. Repeat for all periods.\n5. Check the table against P(1 + r)^n.',
                    'Do not compute every period’s interest from the original principal; that would be simple interest.'),
                self::module('compound-formula', 'Deriving and Applying the Compound-Interest Formula', '5', $algebra,
                    'Use A = P(1 + r)^t for annual compounding and interpret the growth factor.',
                    'The annual compound-interest formula follows from repeated multiplication by the annual growth factor 1 + r. After t complete years, A = P(1 + r)^t. The exponent counts periods, not the interest rate. Interest earned is A − P. The model assumes a constant rate, the stated compounding schedule, and no extra transactions. Estimate the result before calculating: for positive rates the amount must exceed principal and grow as time increases. Always match the precision requested in the question.',
                    '1. Identify P, decimal r, and annual periods t.\n2. Form 1 + r.\n3. Raise it to t before multiplying by P.\n4. Subtract P if interest is requested.\n5. Round the final currency result.',
                    'P(1 + rt) is the simple-interest amount. Do not replace the exponent by multiplication.'),
                self::module('frequency', 'Annual, Quarterly, and Monthly Compounding', '5', $algebra,
                    'Convert a nominal annual rate to a periodic rate and compare compounding schedules.',
                    'For nominal annual rate r compounded m times per year over t years, A = P(1 + r/m)^(mt). Annual, quarterly, and monthly compounding use m = 1, 4, and 12. Dividing the annual rate gives the periodic rate; multiplying years by m gives the number of periods. With the same positive nominal rate and no fees, more frequent compounding gives a larger amount. An effective annual rate is (1 + r/m)^m − 1 and differs from the nominal rate.',
                    '1. Identify the nominal annual rate and frequency m.\n2. Calculate periodic rate r/m.\n3. Calculate number of periods mt.\n4. Evaluate the power and multiply by P.\n5. Compare schedules using the same principal and duration.',
                    'Changing the rate without changing the period count is inconsistent. Monthly compounding does not mean applying the full annual rate every month.'),
                self::module('depreciation', 'Depreciation as Repeated Percentage Decrease', '5–6', $algebra,
                    'Model reducing-balance depreciation and distinguish remaining value from total loss.',
                    'Under reducing-balance depreciation, an item loses a fixed percentage d of its current value each period. The remaining-value factor is 1 − d, so V = P(1 − d)^t after t periods. This differs from straight-line depreciation, which subtracts a fixed amount each period. The cumulative loss is P − V. For 0 < d < 1, value decreases but remains positive in this model. A useful check is that two years at 10% depreciation leave 81% of the original value, not 80%.',
                    '1. Identify original value and depreciation rate.\n2. Convert the rate to a decimal.\n3. Form the remaining factor 1 − d.\n4. Apply it once per period.\n5. Subtract from original value if total loss is requested.',
                    'Use 1 − d, not d, as the remaining-value multiplier. State whether the model is reducing-balance or straight-line.'),
                self::module('finance-context', 'Real-Life Growth and Depreciation Decisions', '6', $algebra,
                    'Choose a growth or decay model from a scenario and interpret its amount within the stated assumptions.',
                    'A financial word problem needs a model before arithmetic. Savings with reinvested interest use a factor greater than 1; reducing-balance depreciation uses a factor between 0 and 1. A comparison must use the same time units and clearly distinguish original value, final amount, interest, and loss. Classroom models omit fees, taxes, changing rates, and market conditions unless stated. The result answers the hypothetical question under its assumptions rather than guaranteeing a real investment outcome.',
                    '1. Identify whether the quantity increases or decreases by a percentage.\n2. Select 1 + r or 1 − d.\n3. Match rate period with time.\n4. Compute and interpret the amount.\n5. Explain which assumptions limit the conclusion.',
                    'A depreciation problem is not solved by adding the percentage. Compare final amounts only when the input conditions are comparable.'),
                self::module('central-inscribed', 'Central and Inscribed Angles', '7–8', $geometry,
                    'Relate a central angle, an intercepted arc, and an inscribed angle subtending the same arc.',
                    'A central angle has its vertex at the circle’s center and its measure equals the intercepted minor arc in degrees. An inscribed angle has its vertex on the circle and measures half its intercepted arc. Consequently, inscribed angles intercepting the same arc are equal. An angle inscribed in a semicircle is 90° because the intercepted arc is 180°. Identify the arc opposite the angle carefully: the vertex of an inscribed angle does not lie on its intercepted arc.',
                    '1. Locate the angle’s vertex.\n2. Identify its intercepted arc.\n3. Use arc measure directly for a central angle or halve it for an inscribed angle.\n4. Reverse the relationship when finding an arc.\n5. Check that the selected arc matches the diagram.',
                    'Not every angle drawn in a circle is central or inscribed. The vertex location determines the theorem.'),
                self::module('chord-angle', 'Angles Formed by Intersecting Chords', '7–8', $geometry,
                    'Use half the sum of intercepted arcs for two chords meeting inside a circle.',
                    'When two chords intersect inside a circle, the measure of an angle is half the sum of the arcs intercepted by that angle and its vertical opposite angle. The formula is θ = (arc₁ + arc₂)/2. This is different from the inscribed-angle theorem because the vertex is inside, rather than on, the circle. Adjacent angles at the intersection are supplementary. Label the endpoints and track which pair of arcs corresponds to the angle you need.',
                    '1. Confirm the vertex is inside the circle.\n2. Identify the intercepted arcs of the angle and its vertical opposite.\n3. Add those arcs.\n4. Divide by 2.\n5. Use supplementary angles to check adjacent angles.',
                    'Use a sum for an interior chord intersection. Do not substitute the exterior half-difference rule.'),
                self::module('external-angle', 'Angles Formed by Secants and Tangents Outside a Circle', '7–8', $geometry,
                    'Calculate an exterior angle from half the difference of its intercepted arcs.',
                    'When the vertex is outside a circle, an angle formed by two secants, two tangents, or a tangent and a secant equals half the difference between the farther and nearer intercepted arcs. Write θ = (far arc − near arc)/2 with the larger arc first. For two tangents, the intercepted major and minor arcs sum to 360°, giving θ = 180° − minor arc. A tangent is perpendicular to the radius at the point of contact. Identify the vertex before selecting a theorem.',
                    '1. Confirm the vertex is exterior.\n2. Mark the farther and nearer arcs.\n3. Subtract the near arc from the far arc.\n4. Divide by 2.\n5. For two tangents, verify using 180° minus the minor arc.',
                    'Using a sum gives the interior-intersection rule, not the exterior rule. Do not confuse an entire major arc with a nearby small arc.'),
                self::module('tangent-length', 'Tangent Segments and the Radius-Tangent Relationship', '9', $geometry,
                    'Use equal tangent segments from an exterior point and a right triangle formed with the center.',
                    'Two tangent segments drawn from the same exterior point to a circle are equal in length. A radius to a tangent point is perpendicular to the tangent, forming a right triangle with the center and exterior point. If the center-to-exterior distance is d and radius is r, tangent length t satisfies t² = d² − r². An exterior point requires d > r. Equal tangents are measured from that common exterior point to their contact points, not arbitrary extensions.',
                    '1. Identify the common exterior point.\n2. Mark equal tangent segments.\n3. Draw a radius to the contact point.\n4. Apply t² + r² = d² if needed.\n5. Check lengths are positive and t < d.',
                    'The radius is perpendicular at the contact point. Do not assume every line through the exterior point is a tangent.'),
                self::module('chord-secant', 'Lengths of Intersecting Chords and Secants', '9', $geometry,
                    'Apply chord-product and external-times-whole secant relationships with correctly labelled segments.',
                    'For two chords intersecting inside a circle, the products of the two pieces of each chord are equal: AP·PB = CP·PD. For two secants from an exterior point P, external₁·whole₁ = external₂·whole₂, where whole means external plus internal. A tangent-secant pair follows tangent² = external·whole. The vertex location determines which segments belong in the products. Draw and label pieces before substituting rather than trying to memorize the order from a sketch.',
                    '1. Locate the common intersection.\n2. Choose the interior chord or exterior secant theorem.\n3. Label pieces and whole lengths.\n4. Set equal products and solve.\n5. Check that a whole secant is longer than its external piece.',
                    'For exterior secants, multiply external by whole, not external by internal. Chord products use the two pieces on the same chord.'),
                self::module('sector-segment', 'Areas of Sectors, Segments, and Shaded Regions', '9–10', $geometry,
                    'Calculate sector area and subtract a triangle to find a minor circular segment or a related shaded region.',
                    'A sector is bounded by two radii and an arc; a segment is bounded by a chord and an arc. For central angle θ in degrees, sector area is (θ/360)πr². A minor segment with 0° < θ ≤ 180° has area (θ/360)πr² − ½r² sin θ, subtracting the isosceles triangle from its sector. For a 90° segment, the triangle area is r²/2. A shaded composite region may require adding or subtracting several familiar areas. Work with exact π expressions until the requested rounding step.',
                    '1. Identify sector versus segment.\n2. Determine radius and central angle.\n3. Compute the fractional circle area.\n4. Subtract the triangle for a minor segment.\n5. Combine component areas for the shaded region and include square units.',
                    'Sector area is not arc length. A segment excludes the triangle, while a sector includes it.'),
            ],
        ];
    }

    /** @return array<string, string> */
    private static function module(string $key, string $title, string $week, string $domain, string $objective, string $concept, string $method, string $mistake): array
    {
        $method = str_replace('\\n', "\n", $method);
        $overview = $title.' develops a focused part of the Grade 10 '.$domain.' curriculum. '.$objective.' This module explains the underlying rule, shows three fully solved examples, and provides guided practice with feedback. Use your notes to sketch a diagram, organize calculations, and explain why each step is valid. Its own discovery cards, practice waves, and 20-question quiz reinforce the same skill.';

        return compact('key', 'title', 'week', 'domain', 'objective', 'concept', 'method', 'mistake', 'overview') + ['hint' => $objective];
    }

    /** @return array{prompt: string, answer: string, options: list<string>, explanation: string} */
    public static function exercise(string $key, int $number): array
    {
        return self::problem($key, $number);
    }

    /** @return array{prompt: string, answer: string, options: list<string>, explanation: string} */
    private static function problem(string $key, int $number): array
    {
        $n = $number + 2;
        $mode = $number % 3;
        $f = fn (float $value): string => self::format($value);
        switch ($key) {
            case 'sine-side':
                $angle = 40 + $number;
                $value = $n * sin(deg2rad($angle)) / sin(deg2rad(30));

                return self::numeric("In triangle ABC, A = 30°, B = {$angle}°, and a = {$n} cm. Find b in cm, to 2 decimals.", $value,
                    "Pair a with A and b with B: b = {$n} sin({$angle}°)/sin(30°) = ".$f($value).' cm. The remaining angle is positive, so the data form a triangle.', $number, [$n * sin(deg2rad(30)) / sin(deg2rad($angle)), $n / sin(deg2rad($angle)), $value ** 2]);
            case 'sine-ambiguous':
                $a = $number + 5;
                $b = 2 * $a + ($mode === 0 ? 1 : ($mode === 1 ? 0 : -1));
                $answer = $mode === 0 ? '0 triangles' : ($mode === 1 ? '1 triangle' : '2 triangles');
                $reason = $mode === 0 ? 'Here a < h, so the opposite side cannot reach the base.' : ($mode === 1 ? 'Here a = h, giving B = 90° and one triangle.' : 'Here h < a < b. Both B and 180° − B leave a positive third angle.');

                return self::choice("SSA data: A = 30°, a = {$a} cm, b = {$b} cm. How many valid triangles exist?", $answer,
                    ['0 triangles', '1 triangle', '2 triangles', 'Infinitely many triangles'], "The height h = b sin A = {$b}/2 = ".$f($b / 2)." cm. {$reason}", $number);
            case 'cosine-side':
                $angle = [60, 90, 120][$mode];
                $b = $n + 3;
                $square = $n ** 2 + $b ** 2 - 2 * $n * $b * cos(deg2rad($angle));

                return self::numeric("Two sides are {$n} cm and {$b} cm with included angle {$angle}°. Find the opposite side in cm, to 2 decimals.", sqrt($square),
                    "c² = {$n}² + {$b}² − 2({$n})({$b}) cos({$angle}°) = ".$f($square).'. Take the positive square root: c = '.$f(sqrt($square)).' cm.', $number, [$square, sqrt($n ** 2 + $b ** 2), $n + $b]);
            case 'cosine-angle':
                $a = 3 * $n;
                $b = 4 * $n;
                $c = 5 * $n;
                $opposite = [$a, $b, $c][$mode];
                [$side1, $side2] = $mode === 0 ? [$b, $c] : ($mode === 1 ? [$a, $c] : [$a, $b]);
                $value = rad2deg(acos(($side1 ** 2 + $side2 ** 2 - $opposite ** 2) / (2 * $side1 * $side2)));

                return self::numeric("A triangle has sides {$a}, {$b}, and {$c} cm. Find the angle opposite {$opposite} cm in degrees, to 2 decimals.", $value,
                    "cos θ = ({$side1}² + {$side2}² − {$opposite}²)/(2·{$side1}·{$side2}). Taking arccos in degrees gives θ = ".$f($value).'°.', $number, [180 - $value, $value / 2, 180 - 2 * $value]);
            case 'coordinates':
                $x = ($number % 2 === 0 ? 1 : -1) * $n;
                $y = ($number % 4 < 2 ? 1 : -1) * ($n + 1);
                $answer = $x > 0 ? ($y > 0 ? 'Quadrant I' : 'Quadrant IV') : ($y > 0 ? 'Quadrant II' : 'Quadrant III');

                return self::choice("Which quadrant contains ({$x}, {$y})?", $answer, ['Quadrant I', 'Quadrant II', 'Quadrant III', 'Quadrant IV'],
                    "For ({$x}, {$y}), the first coordinate gives horizontal direction and the second vertical direction. The sign pattern places it in {$answer}; neither coordinate is zero.", $number);
            case 'translation':
                $x = $n - 5;
                $y = 2 * $n;
                $h = $n + 1;
                $k = -3;
                $answer = self::point($x + $h, $y + $k);

                return self::choice("Translate ({$x}, {$y}) by vector ({$h}, {$k}). What is its image?", $answer,
                    [$answer, self::point($x - $h, $y - $k), self::point($x, $y), self::point($x + $h, $y - $k)],
                    "Apply (x, y) → (x + {$h}, y − 3): ({$x} + {$h}, {$y} − 3) = {$answer}. Every vertex must use the same displacement.", $number);
            case 'reflection':
                $x = $n;
                $y = $n + 4;
                $line = ['x-axis', 'y-axis', 'line y = x'][$mode];
                $answer = [self::point($x, -$y), self::point(-$x, $y), self::point($y, $x)][$mode];

                return self::choice("Reflect ({$x}, {$y}) across the {$line}. Find its image.", $answer,
                    [self::point($x, -$y), self::point(-$x, $y), self::point($y, $x), self::point(-$x, -$y)],
                    "Across the {$line}, use ".['(x, −y)', '(−x, y)', '(y, x)'][$mode].". The image is {$answer}; reflecting again returns ({$x}, {$y}).", $number);
            case 'rotation':
                $x = $n;
                $y = $n + 3;
                $angle = [90, 180, 270][$mode];
                $answer = [self::point(-$y, $x), self::point(-$x, -$y), self::point($y, -$x)][$mode];

                return self::choice("Rotate ({$x}, {$y}) {$angle}° counterclockwise about the origin. Find its image.", $answer,
                    [self::point(-$y, $x), self::point(-$x, -$y), self::point($y, -$x), self::point($y, $x)],
                    "A {$angle}° counterclockwise turn uses ".['(−y, x)', '(−x, −y)', '(y, −x)'][$mode].". Substitution gives {$answer}. Its squared distance from the origin is unchanged.", $number);
            case 'bearings':
                $distance = $n + 10;
                $angle = 40 + $number;
                $value = sqrt(2 * $distance ** 2 * (1 - cos(deg2rad($angle))));

                return self::numeric('Two boats leave one harbor on bearings 000° and '.str_pad((string) $angle, 3, '0', STR_PAD_LEFT)."°. Each travels {$distance} km. Find their separation in km, to 2 decimals.", $value,
                    "The interior angle between the paths is {$angle}°. By the cosine rule, d² = {$distance}² + {$distance}² − 2({$distance})² cos({$angle}°). Thus d = ".$f($value).' km.', $number, [2 * $distance, $distance * sin(deg2rad($angle)), $distance * cos(deg2rad($angle))]);
            case 'quadratic-sign':
                $r = $n;
                $s = $n + 4;
                $x = [$r - 1, $r + 1, $s][$mode];
                $product = ($x - $r) * ($x - $s);
                $answer = $product > 0 ? 'Positive' : ($product < 0 ? 'Negative' : 'Zero');

                return self::choice("What is the sign of f(x) = (x − {$r})(x − {$s}) at x = {$x}?", $answer, ['Positive', 'Negative', 'Zero', 'Undefined'],
                    "Substitute x = {$x}: ({$x} − {$r})({$x} − {$s}) = {$product}. This value is ".strtolower($answer).'. The roots divide the number line into constant-sign intervals.', $number);
            case 'quadratic-interval':
                $r = $n;
                $s = $n + 5;
                $symbol = ['<', '≤', '≥'][$mode];
                $answer = ["({$r}, {$s})", "[{$r}, {$s}]", "(−∞, {$r}] ∪ [{$s}, ∞)"][$mode];

                return self::choice("Solve (x − {$r})(x − {$s}) {$symbol} 0. Choose the interval solution.", $answer,
                    ["({$r}, {$s})", "[{$r}, {$s}]", "(−∞, {$r}] ∪ [{$s}, ∞)", "(−∞, {$r}) ∪ ({$s}, ∞)"],
                    "The roots are {$r} and {$s}. With positive leading coefficient, the product is negative between roots and positive outside. Applying {$symbol} and its endpoint rule gives {$answer}.", $number);
            case 'quadratic-model':
                $area = $n * ($n + 3);

                return self::numeric("A rectangle has width x > 0 and length x + 3 metres. Its area must be at most {$area} m². What is the greatest allowed width in metres?", $n,
                    "x(x + 3) ≤ {$area} gives (x − {$n})(x + ".($n + 3).') ≤ 0. The algebraic interval is [−'.($n + 3).", {$n}], but width requires x > 0. Thus 0 < x ≤ {$n}; the greatest width is {$n} m.", $number, [$n + 3, $area, 2 * $n]);
            case 'quadratic-region':
                $c = $n;
                $x = ($number % 5) - 2;
                $boundary = $x ** 2 + $c;
                $y = $boundary + $mode - 1;
                $yes = $y >= $boundary;

                return self::choice("For y ≥ x² + {$c}, classify the point ({$x}, {$y}).", $yes ? 'Included in the solution' : 'Not in the solution',
                    ['Included in the solution', 'Not in the solution', 'Every point is a solution', 'Only x = 0 is allowed'],
                    "At x = {$x}, the boundary y-value is {$x}² + {$c} = {$boundary}. Compare {$y} ≥ {$boundary}: ".($yes ? 'true' : 'false').'. Equality is included because the boundary is solid.', $number);
            case 'linear-region':
                $x = $n;
                $b = $n + 3;
                $boundary = 2 * $x + $b;
                $y = $boundary + $mode - 1;
                $yes = $y <= $boundary;

                return self::choice("For y ≤ 2x + {$b}, classify the point ({$x}, {$y}).", $yes ? 'Included in the solution' : 'Not in the solution',
                    ['Included in the solution', 'Not in the solution', 'Every point is a solution', 'Only points above the line'],
                    "Evaluate 2({$x}) + {$b} = {$boundary}. Since {$y} ≤ {$boundary} is ".($yes ? 'true' : 'false').', the point is '.($yes ? 'included' : 'excluded').'. A non-strict sign includes the line itself.', $number);
            case 'absolute-equation':
                $h = $n;
                $r = $n + 3;
                $answer = '{−3, '.($h + $r).'}';

                return self::choice("Solve |x − {$h}| = {$r}. Choose the complete real solution set.", $answer,
                    [$answer, '{'.($h + $r).'}', '{−3}', '{'.(-$h - $r).', 3}'],
                    "Distance {$r} from {$h} gives x = {$h} − {$r} = −3 or x = {$h} + {$r} = ".($h + $r).". Both produce absolute value {$r}.", $number);
            case 'absolute-inequality':
                $h = $n;
                $r = $n + 2;
                $right = $h + $r;
                $symbol = ['<', '≤', '>'][$mode];
                $answer = ["(−2, {$right})", "[−2, {$right}]", "(−∞, −2) ∪ ({$right}, ∞)"][$mode];

                return self::choice("Solve |x − {$h}| {$symbol} {$r}. Choose the interval solution.", $answer,
                    ["(−2, {$right})", "[−2, {$right}]", "(−∞, −2) ∪ ({$right}, ∞)", "(−∞, −2] ∪ [{$right}, ∞)"],
                    "The distance boundaries are {$h} − {$r} = −2 and {$h} + {$r} = {$right}. Less-than selects the inside; greater-than selects the outside. The {$symbol} endpoint rule gives {$answer}.", $number);
            case 'position':
                $start = $n;
                $last = $n + 36;
                $measure = ['Q₁', 'D₅', 'P₉₀'][$mode];
                $position = [5, 10, 18][$mode];
                $value = $start + 2 * ($position - 1);

                return self::numeric("The 19 sorted values are {$start}, ".($start + 2).', '.($start + 4).", …, {$last} (step 2). Using L = p(n + 1), find {$measure}.", $value,
                    "There are 19 observations. The {$measure} position is ".['(1/4)·20 = 5', '(5/10)·20 = 10', '(90/100)·20 = 18'][$mode].". The {$position}th value is {$start} + 2({$position} − 1) = {$value}.", $number, [$position, $start + 18, $last]);
            case 'plots':
                $a = $n;
                $b = $n + 2;
                $c = $n + 5;
                if ($mode !== 0) {
                    $q1 = $n + 4;
                    $median = $n + 9;
                    $q3 = $n + 16;

                    return self::numeric("A box plot has five-number summary ({$n}, {$q1}, {$median}, {$q3}, ".($n + 20).'). Find '.($mode === 1 ? 'its median.' : 'its third quartile.'), $mode === 1 ? $median : $q3,
                        "The ordered summary is minimum, Q₁, median, Q₃, maximum. Thus the box runs from {$q1} to {$q3}, and its median line is at {$median}. The requested value is ".($mode === 1 ? $median : $q3).'. The box contains the middle 50% by rank.', $number, [$n, $q1, $n + 20]);
                }

                return self::numeric("Three consecutive classes have frequencies {$a}, {$b}, and {$c}. What cumulative frequency is plotted at the third upper boundary?", $a + $b + $c,
                    "Cumulative frequency adds every class through the boundary: {$a} + {$b} + {$c} = ".($a + $b + $c).'. The cumulative polygon cannot decrease as class boundaries increase.', $number, [$c, $a + $b, ($a + $b + $c) / 3]);
            case 'outliers':
                $q1 = 2 * $n;
                $q3 = $q1 + 8;
                $upper = $q3 + 12;
                if ($mode === 0) {
                    return self::numeric("A data set has Q₁ = {$q1} and Q₃ = {$q3}. Find its interquartile range.", 8,
                        "IQR = Q₃ − Q₁ = {$q3} − {$q1} = 8. This spread describes the middle 50% of observations, rather than the full range.", $number, [$q3 + $q1, 4, 12]);
                }
                if ($mode === 1) {
                    return self::numeric("A data set has Q₁ = {$q1} and Q₃ = {$q3}. Find the upper 1.5-IQR fence.", $upper,
                        "IQR = {$q3} − {$q1} = 8. Upper fence = Q₃ + 1.5 IQR = {$q3} + 12 = {$upper}. Only values strictly above this fence are flagged on the high side.", $number, [$q3 + 8, $q1 + 12, $q3 - 12]);
                }
                $value = $upper + 1;

                return self::choice("Q₁ = {$q1}, Q₃ = {$q3}. How does observation {$value} compare with the 1.5-IQR fences?", 'High outlier',
                    ['High outlier', 'Low outlier', 'Exactly on the upper fence', 'Inside the fences'],
                    "IQR = 8, so the upper fence is {$q3} + 12 = {$upper}. Observation {$value} is strictly larger and is flagged as a high outlier; investigate rather than automatically delete it.", $number);
            case 'percentile-rank':
                $below = $n + 10;
                $equal = 2;
                $total = 100;
                $value = $below + 1;

                return self::numeric("Among {$total} scores, {$below} are below a target score and {$equal} equal it. Find its midrank percentile rank, PR = 100(B + 0.5E)/N.", $value,
                    "B = {$below}, E = 2, N = 100. PR = 100({$below} + 0.5·2)/100 = {$value}. This is relative standing in that reference group, not the percentage of items answered correctly.", $number, [$below, $below + 2, 100 - $value]);
            case 'rational-power':
                $base = $n ** 3;
                $value = $n ** 2;

                return self::numeric("Evaluate {$base}^(2/3) as a real number.", $value,
                    "The denominator 3 specifies a cube root: ∛{$base} = {$n}. The numerator 2 then squares it: {$n}² = {$value}.", $number, [$n, $base * 2 / 3, $base ** 2]);
            case 'radical-simplify':
                $radicand = 2 * $n ** 2;
                $answer = $n.'√2';

                return self::choice("Simplify √{$radicand} in exact radical form.", $answer,
                    [$answer, (2 * $n).'√2', $n.'√3', (2 * $n).''],
                    "{$radicand} = {$n}²·2. Extract the square factor: √{$radicand} = {$n}√2. The remaining radicand 2 has no square factor greater than 1.", $number);
            case 'radical-add':
                $a = $n;
                $b = $n + 3;
                if ($mode === 1) {
                    $answer = '3√5';

                    return self::choice("Simplify {$b}√5 − {$a}√5 exactly.", $answer,
                        [$answer, ($a + $b).'√5', '3', '3√10'],
                        "Both terms share √5. Subtract coefficients: ({$b} − {$a})√5 = 3√5. The radical part remains unchanged.", $number);
                }
                $answer = ($a + $b).'√5';

                return self::choice("Simplify {$a}√5 + {$b}√5 exactly.", $answer,
                    [$answer, ($a + $b).'√10', ($a * $b).'√5', '3√5'],
                    "The terms share √5, so combine only their coefficients: ({$a} + {$b})√5 = {$answer}. The radicand remains 5.", $number);
            case 'radical-product':
                $a = $n;
                $b = $n + 1;
                if ($mode === 2) {
                    return self::numeric("Expand and simplify ({$n} + √2)({$n} − √2).", $n ** 2 - 2,
                        "These factors are conjugates. The cross terms cancel, so the product is {$n}² − (√2)² = ".($n ** 2).' − 2 = '.($n ** 2 - 2).'.', $number, [$n ** 2 + 2, ($n - 2) ** 2, $n - 2]);
                }
                $coefficient = 3 * $a * $b;
                $answer = $coefficient.'√2';

                return self::choice("Simplify ({$a}√3)({$b}√6) exactly.", $answer,
                    [$answer, ($a * $b).'√2', ($a * $b).'√9', (6 * $a * $b).'√2'],
                    "Multiply coefficients and radicands: {$a}·{$b}√18 = ".($a * $b)."·3√2 = {$answer}.", $number);
            case 'rationalize':
                $numerator = 2 * $n;
                if ($mode === 1) {
                    $radicand = $n ** 2 + 1;
                    $answer = "√{$radicand} − {$n}";

                    return self::choice("Rationalize 1/(√{$radicand} + {$n}) using its conjugate. Leave the square root unexpanded.", $answer,
                        [$answer, "√{$radicand} + {$n}", "{$n} − √{$radicand}", "1/√{$radicand}"],
                        "Multiply by (√{$radicand} − {$n})/(√{$radicand} − {$n}). The denominator becomes {$radicand} − {$n}² = 1, leaving {$answer}.", $number);
                }
                $answer = $n.'√2';

                return self::choice("Rationalize and simplify {$numerator}/√2 exactly.", $answer,
                    [$answer, $numerator.'√2', $n.'', $numerator.''],
                    "Multiply top and bottom by √2: {$numerator}√2/2 = {$n}√2. Multiplying by √2/√2 keeps the value unchanged.", $number);
            case 'discriminant':
                $b = -($n + 2);
                $c = 2 * $n;
                $value = $b ** 2 - 4 * $c;

                return self::numeric('For x² − '.($n + 2)."x + {$c} = 0, calculate the discriminant.", $value,
                    "a = 1, b = {$b}, c = {$c}. D = b² − 4ac = ({$b})² − 4(1)({$c}) = {$value}. The sign determines the number of real roots.", $number, [$b ** 2 + 4 * $c, -$b ** 2 - 4 * $c, abs($b)]);
            case 'root-nature':
                $b = -2 * $n;
                $c = $n ** 2 + ($mode - 1);
                $discriminant = -4 * ($mode - 1);
                $answer = ['Two distinct rational real roots', 'One repeated real root', 'No real roots'][$mode];

                return self::choice('Classify the roots of x² − '.(2 * $n)."x + {$c} = 0.", $answer,
                    ['Two distinct rational real roots', 'One repeated real root', 'No real roots', 'Two distinct irrational real roots'],
                    "D = ({$b})² − 4({$c}) = {$discriminant}. ".['A positive perfect square gives two distinct rational real roots.', 'Zero gives a repeated real root.', 'A negative discriminant gives no real roots.'][$mode], $number);
            case 'quadratic-table':
                $a = $n;
                $y0 = 3;
                $y1 = $a + 5;
                $y2 = 4 * $a + 7;

                return self::numeric("A quadratic table gives f(0) = {$y0}, f(1) = {$y1}, f(2) = {$y2}. Find a in f(x) = ax² + bx + c.", $a,
                    'For unit x-steps the second difference is '.($y2 - 2 * $y1 + $y0)." = 2a, so a = {$a}. Then c = 3 and b = 2, giving a rule that matches all three pairs.", $number, [2 * $a, $y1 - $y0, $y0]);
            case 'quadratic-graph':
                $h = $n;
                $k = -$n;
                $a = $n + 1;
                $x = $h + 1;
                $y = $a + $k;

                return self::numeric("A parabola has vertex ({$h}, {$k}) and passes through ({$x}, {$y}). Find a in y = a(x − {$h})² − {$n}.", $a,
                    "Substitute ({$x}, {$y}): {$y} = a({$x} − {$h})² − {$n} = a − {$n}. Thus a = ".($y + $n).'. The coefficient is positive, so the vertex is a minimum.', $number, [-$a, $y, $n]);
            case 'quadratic-zeros':
                $r = $n;
                $s = $n + 2;
                $a = 2 + $mode;
                $constant = $a * $r * $s;

                return self::numeric("A quadratic has zeros {$r} and {$s}, with f(0) = {$constant}. Find a in f(x) = a(x − {$r})(x − {$s}).", $a,
                    "At x = 0, f(0) = a(−{$r})(−{$s}) = ".($r * $s)."a. Therefore a = {$constant}/".($r * $s)." = {$a}. Both stated zeros make one factor zero.", $number, [1, -$a, $r * $s]);
            case 'biquadratic':
                $sum = $n ** 2 + 1;
                $product = $n ** 2;
                $answer = "{−{$n}, −1, 1, {$n}}";

                return self::choice("Solve x⁴ − {$sum}x² + {$product} = 0 over the reals. Choose all roots.", $answer,
                    [$answer, "{1, {$n}}", '{1, '.$product.'}', "{−{$n}, {$n}}"],
                    "Set u = x². Then u² − {$sum}u + {$product} = (u − 1)(u − {$product}) = 0. Thus x² = 1 or {$product}, giving x = ±1 or ±{$n}.", $number);
            case 'quadratic-application':
                $h = $n;
                $k = 10 * $n + 25;

                return self::numeric("A model gives height H(t) = −(t − {$h})² + {$k} metres for 0 ≤ t ≤ ".(2 * $h).'. What is the maximum height in metres?', $k,
                    "The negative squared term is at most 0 and equals 0 at t = {$h}, which is in the allowed domain. The vertex is ({$h}, {$k}), so the maximum height is {$k} m.", $number, [$h, -$k, $k - $h ** 2]);
            case 'radical-linear':
                $c = $n + 3;
                $value = $n ** 2 - $c;

                return self::numeric("Solve √(x + {$c}) = {$n} over the reals.", $value,
                    "The right side is nonnegative. Squaring gives x + {$c} = {$n}² = ".($n ** 2).", so x = {$value}. Substitution gives √".($n ** 2)." = {$n}, verifying the solution.", $number, [$n - $c, $n ** 2 + $c, $c - $n ** 2]);
            case 'radical-extraneous':
                $d = $n;
                $c = $n ** 2;
                $a = 2 * $d + 1;
                $answer = $a;

                return self::numeric("Solve √(x + {$c}) = x − {$d} over the reals.", $answer,
                    "The right side requires x ≥ {$d}. Squaring gives x + {$c} = x² − ".(2 * $d)."x + {$c}, so x(x − {$a}) = 0. The candidate 0 fails x ≥ {$d}; x = {$a} works because both sides equal ".($d + 1).'.', $number, [0, $d, -$a]);
            case 'circle-expand':
                $h = $n;
                $k = 2;
                $r = $n + 3;
                $constant = $h ** 2 + $k ** 2 - $r ** 2;

                return self::numeric("Expand (x − {$h})² + (y − 2)² = {$r}² into x² + y² + Dx + Ey + F = 0. Find F.", $constant,
                    "The constant after moving the radius term is F = {$h}² + 2² − {$r}² = {$constant}. The linear coefficients are D = −".(2 * $h).' and E = −4.', $number, [$h ** 2 + $k ** 2 + $r ** 2, -$constant, $h + $k - $r]);
            case 'circle-center':
                $h = $n;
                $k = -3;
                $r = $n + 2;
                $constant = $h ** 2 + $k ** 2 - $r ** 2;
                $sign = $constant < 0 ? '− '.abs($constant) : '+ '.$constant;

                return self::numeric('For x² + y² − '.(2 * $h)."x + 6y {$sign} = 0, find the circle’s radius.", $r,
                    "Complete the squares: (x − {$h})² + (y + 3)² = {$h}² + 9 − ({$constant}) = ".($r ** 2).". The center is ({$h}, −3) and radius is {$r}.", $number, [$r ** 2, 2 * $r, $h]);
            case 'circle-graph':
                $r = $n + 3;
                $h = $n;
                $x = $h + $r + $mode - 1;
                $d = $x - $h;
                $answer = ['Inside', 'On the circle', 'Outside'][$mode];

                return self::choice("For (x − {$h})² + y² = ".($r ** 2).", classify point ({$x}, 0).", $answer,
                    ['Inside', 'On the circle', 'Outside', 'At the center'],
                    "Center is ({$h}, 0), radius {$r}. Squared distance is ({$x} − {$h})² = ".($d ** 2).', compared with r² = '.($r ** 2).'. The point is '.strtolower($answer).'.', $number);
            case 'circle-diameter':
                $left = $n;
                $right = $n + 2 * ($n + 1);
                $center = ($left + $right) / 2;
                $r = $n + 1;

                return self::numeric("A circle has diameter endpoints ({$left}, 4) and ({$right}, 4). Find r² for its equation.", $r ** 2,
                    'The midpoint center is ('.$f($center).", 4). Diameter length is {$right} − {$left} = ".(2 * $r).", so r = {$r} and r² = ".($r ** 2).'. The endpoint coordinates satisfy the resulting equation.', $number, [$r, 4 * $r ** 2, 2 * $r ** 2]);
            case 'circle-condition':
                $h = $n;
                $k = -2;
                $x = $h + 3 * $n;
                $y = $k + 4 * $n;
                $square = 25 * $n ** 2;

                return self::numeric("A circle has center ({$h}, {$k}) and passes through ({$x}, {$y}). Find r².", $square,
                    'The displacements from the center are '.(3 * $n).' and '.(4 * $n).'. Hence r² = '.(3 * $n).'² + '.(4 * $n)."² = {$square}; use this on the right side of the center-radius equation.", $number, [5 * $n, 7 * $n, 49 * $n ** 2]);
            case 'coordinate-geometry':
                $x1 = -$n;
                $y1 = 2;
                $x2 = 2 * $n;
                $y2 = 4 * $n + 2;

                return self::numeric("Find the distance between ({$x1}, {$y1}) and ({$x2}, {$y2}).", 5 * $n,
                    'Horizontal difference is '.(3 * $n).' and vertical difference is '.(4 * $n).'. Distance = √('.(3 * $n).'² + '.(4 * $n).'²) = √'.(25 * $n ** 2).' = '.(5 * $n).'.', $number, [7 * $n, $n, 25 * $n ** 2]);
            case 'statistical-report':
                $yes = 2 * $n;
                $total = 5 * $n;

                return self::numeric("A report shows {$yes} of {$total} surveyed learners prefer a display. What percentage of the surveyed learners is that?", 40,
                    "Use the surveyed group as denominator: ({$yes}/{$total})·100 = 40%. This describes this sample; representativeness must be checked before making a wider claim.", $number, [60, 2.5, 250]);
            case 'sampling':
                $sample = 10 * $n;
                $population = 100 * $n;

                return self::choice("A report surveys {$sample} volunteers from one sports club and claims to represent all {$population} school learners. What is the main concern?", 'Selection bias: one club may not represent the school',
                    ['Selection bias: one club may not represent the school', 'A large population guarantees representativeness', 'Volunteering guarantees random selection', 'The sample and population are necessarily identical'],
                    "The {$sample} volunteers come from one club, so the sample frame can exclude learners with different experiences. The {$population}-learner population is broader; sample size alone does not remove selection bias.", $number);
            case 'exclusive':
                $total = 4 * $n;
                $a = $n;
                $b = $n + 1;

                return self::numeric("A bag has {$a} red, {$b} blue, and ".($total - $a - $b).' green counters. One is drawn uniformly. Find P(red or blue), to 2 decimals.', ($a + $b) / $total,
                    "A single draw cannot be both red and blue, so these events are mutually exclusive. P(red or blue) = ({$a} + {$b})/{$total} = ".$f(($a + $b) / $total).'.', $number, [$a / $total, $a * $b / $total ** 2, 1 - ($a + $b) / $total]);
            case 'union':
                $total = 10 * $n;
                $a = 4 * $n;
                $b = 3 * $n;
                $both = $n;

                return self::numeric("Of {$total} learners, {$a} join art, {$b} join music, and {$both} join both. Find P(art or music), to 2 decimals.", 0.6,
                    "Subtract the overlap once: n(A ∪ B) = {$a} + {$b} − {$both} = ".(6 * $n).". Divide by {$total}: P(A ∪ B) = 0.60. The remainder belongs to neither group.", $number, [0.7, 0.1, 0.12]);
            case 'complement':
                $total = 100;
                $favorable = $n + 7;

                return self::numeric("A spinner has {$total} equal sectors; {$favorable} win a prize. Find P(no prize), to 2 decimals.", (100 - $favorable) / 100,
                    "The complement has 100 − {$favorable} = ".(100 - $favorable)." sectors. P(no prize) = 1 − {$favorable}/100 = ".$f((100 - $favorable) / 100).'. The two probabilities sum to 1.', $number, [$favorable / 100, 1 / $favorable, 1 - $favorable / 200]);
            case 'independent':
                $total = $n + 3;

                return self::numeric("A fair {$total}-sector spinner has one marked sector. Spin independently twice. Find P(marked both times), to 4 decimals.", 1 / $total ** 2,
                    "Each spin has probability 1/{$total}. Independence lets us multiply: P(both) = (1/{$total})² = ".self::format(1 / $total ** 2, 4).'. Spinning twice does not remove sectors.', $number, [2 / $total, 1 / $total, 1 / ($total * ($total - 1))], 4);
            case 'dependent':
                $red = $n;
                $total = $n + 5;
                $value = $red / $total * ($red - 1) / ($total - 1);

                return self::numeric("A bag has {$red} red and 5 blue counters. Draw twice without replacement. Find P(two red), to 4 decimals.", $value,
                    "First red: {$red}/{$total}. Given a red first draw, second red: ".($red - 1).'/'.($total - 1).'. Multiply: '.$red."/{$total} × ".($red - 1).'/'.($total - 1).' = '.self::format($value, 4).'.', $number, [($red / $total) ** 2, ($red - 1) / ($total - 1), $red / $total], 4);
            case 'conditional':
                $group = 3 * $n;
                $both = $n + 1;
                $grand = 5 * $n;

                return self::numeric("A table has {$grand} learners in total. Of {$group} bus riders, {$both} attend music. Given a learner is a bus rider, find P(music), to 4 decimals.", $both / $group,
                    "The given condition restricts the sample space to {$group} bus riders. Of them {$both} attend music, so P(music | bus) = {$both}/{$group} = ".self::format($both / $group, 4).". The grand total {$grand} is not the conditional denominator.", $number, [$both / $grand, $group / $grand, ($group - $both) / $group], 4);
            case 'simple-compound':
                $principal = 1000 * $n;
                $simple = $principal * 1.1;
                $compound = $principal * 1.05 ** 2;
                $value = $compound - $simple;

                return self::numeric("₱{$principal} earns 5% yearly for 2 years. How much more is the annual-compound amount than the simple-interest amount, in pesos to 2 decimals?", $value,
                    "Simple amount = {$principal}(1 + 0.05·2) = ₱".$f($simple).". Compound amount = {$principal}(1.05)² = ₱".$f($compound).'. Their difference is ₱'.$f($value).', caused by interest on first-year interest.', $number, [$principal * 0.1, $principal * 0.05, $compound - $principal]);
            case 'repeated-interest':
                $principal = 100 * $n;
                $first = $principal * 1.1;
                $second = $first * 1.1;

                return self::numeric("A balance starts at ₱{$principal}. Apply 10% interest, add it to the balance, then apply 10% again. Find the closing balance, to 2 decimals.", $second,
                    'First closing balance = '.$principal.' × 1.10 = ₱'.$f($first).'. Second interest = 0.10 × '.$f($first).' = ₱'.$f($first * 0.1).'. Add it: second closing balance = ₱'.$f($second).'.', $number, [$principal * 1.2, $first, $second - $principal]);
            case 'compound-formula':
                $principal = 1000 * $n;
                $years = 2 + $mode;
                $value = $principal * 1.04 ** $years;

                return self::numeric("Invest ₱{$principal} at 4% per year compounded annually for {$years} years, with no transactions. Find the amount in pesos, to 2 decimals.", $value,
                    "Use A = P(1 + r)^t with P = {$principal}, r = 0.04, t = {$years}: A = {$principal}(1.04)^{$years} = ₱".$f($value).'. The interest alone would be this amount minus principal.', $number, [$principal * (1 + 0.04 * $years), $value - $principal, $principal * 1.04]);
            case 'frequency':
                $principal = 1000 * $n;
                $m = [1, 4, 12][$mode];
                $name = ['annually', 'quarterly', 'monthly'][$mode];
                $value = $principal * (1 + 0.12 / $m) ** $m;

                return self::numeric("₱{$principal} is invested at a nominal annual rate of 12% compounded {$name} for 1 year. Find the amount, to 2 decimals.", $value,
                    "There are {$m} periods, each at 0.12/{$m}. A = {$principal}(1 + 0.12/{$m})^{$m} = ₱".$f($value).'. The rate and number of periods must use the same frequency.', $number, [$principal * (1 + 0.12 / $m), $principal * (1.12 ** (12 * $m)), $value - $principal]);
            case 'depreciation':
                $principal = 2000 * $n;
                $years = 2 + $mode;
                $value = $principal * 0.9 ** $years;

                return self::numeric("Equipment worth ₱{$principal} loses 10% of its current value yearly. Find its reducing-balance value after {$years} years, to 2 decimals.", $value,
                    "The remaining factor is 1 − 0.10 = 0.90. V = {$principal}(0.90)^{$years} = ₱".$f($value).'. Each percentage loss uses the current value, not the original value.', $number, [$principal * (1 - 0.1 * $years), $principal * 0.1 ** $years, $principal - $value]);
            case 'finance-context':
                $principal = 1000 * $n;
                $growth = $number % 2 === 0;
                $factor = $growth ? 1.06 : 0.94;
                $value = $principal * $factor ** 3;
                $verb = $growth ? 'grows by 6%' : 'depreciates by 6%';

                return self::numeric("A value begins at ₱{$principal} and {$verb} of its current amount each year. Find the value after 3 years, to 2 decimals.", $value,
                    'This is '.($growth ? 'growth, so use 1 + 0.06 = 1.06' : 'reducing-balance decay, so use 1 − 0.06 = 0.94').". After 3 years: {$principal}({$factor})³ = ₱".$f($value).'. This assumes a constant rate and no other changes.', $number, [$principal * (1 + ($growth ? 0.18 : -0.18)), $principal * ($growth ? 0.94 : 1.06) ** 3, abs($value - $principal)]);
            case 'central-inscribed':
                $arc = 40 + 2 * $n;
                $central = $number % 2 === 0;
                $value = $central ? $arc : $arc / 2;

                return self::numeric("An intercepted arc measures {$arc}°. Find the ".($central ? 'central' : 'inscribed').' angle subtending that arc, in degrees.', $value,
                    ($central ? 'A central angle equals its intercepted arc' : 'An inscribed angle is half its intercepted arc').', so θ = '.($central ? $arc : $arc.'/2')." = {$value}°. The vertex is ".($central ? 'at the center.' : 'on the circle.'), $number, [$central ? $arc / 2 : $arc, 2 * $arc, 180 - $value]);
            case 'chord-angle':
                $arc1 = 30 + $n;
                $arc2 = 50 + 2 * $n;
                $value = ($arc1 + $arc2) / 2;

                return self::numeric("Two chords intersect inside a circle. An angle and its vertical opposite intercept arcs {$arc1}° and {$arc2}°. Find the angle, in degrees.", $value,
                    "For an interior chord intersection, θ = (arc₁ + arc₂)/2 = ({$arc1} + {$arc2})/2 = {$value}°. Adjacent angles would be supplementary to it.", $number, [($arc2 - $arc1) / 2, $arc1 + $arc2, $arc1 / 2]);
            case 'external-angle':
                $type = ['two secants', 'a tangent and a secant', 'two tangents'][$mode];
                $near = 30 + $n;
                $far = $mode === 2 ? 360 - $near : 150 + $n;
                $value = ($far - $near) / 2;

                return self::numeric("An exterior angle is formed by {$type}. The farther arc is {$far}° and nearer arc {$near}°. Find the angle, in degrees.", $value,
                    "The vertex is outside, so use half the difference: θ = ({$far} − {$near})/2 = {$value}°. ".($mode === 2 ? "For two tangents this also equals 180° − {$near}°." : 'Do not use the half-sum rule for an interior intersection.'), $number, [($far + $near) / 2, $far - $near, $near / 2]);
            case 'tangent-length':
                $radius = 3 * $n;
                $distance = 5 * $n;
                $value = 4 * $n;

                return self::numeric("Point P is {$distance} cm from a circle’s center; radius is {$radius} cm. Find the length of a tangent from P, in cm.", $value,
                    "The radius is perpendicular to the tangent, so t² = {$distance}² − {$radius}² = ".(16 * $n ** 2).". Thus t = {$value} cm. The other tangent from P has the same length.", $number, [$distance - $radius, $distance + $radius, 16 * $n ** 2]);
            case 'chord-secant':
                if ($mode === 0) {
                    $a = 2 * $n;
                    $b = 6;
                    $c = 3;

                    return self::numeric("Two chords intersect inside a circle. One has pieces {$a} and {$b} cm; the other has pieces {$c} and x cm. Find x.", 4 * $n,
                        "Equal chord products give {$a}·{$b} = {$c}·x. Divide by {$c}: x = ".(4 * $n).' cm. Each product uses the two pieces on one chord.', $number, [2 * $n, 12 * $n, $a + $b - $c]);
                }
                $external1 = $n;
                $whole1 = ($mode === 1 ? 6 : 4) * $n;
                if ($mode === 1) {
                    $external2 = 2 * $n;

                    return self::numeric("Two secants start at P. The first has external length {$external1} and whole length {$whole1} cm. The second has external length {$external2} cm. Find its whole length.", 3 * $n,
                        "Use external × whole: {$external1}·{$whole1} = {$external2}·w, giving w = ".(3 * $n).' cm. Its internal piece is whole minus external, which is '.$n.' cm and is positive.', $number, [$n, 6 * $n, 3 * $n ** 2]);
                }

                return self::numeric("From exterior point P, a secant has external length {$external1} cm and whole length {$whole1} cm. Find the tangent length from P.", 2 * $n,
                    "Tangent² = external × whole = {$external1}·{$whole1} = ".(4 * $n ** 2).'. Taking the positive root gives tangent = '.(2 * $n).' cm.', $number, [4 * $n ** 2, 3 * $n, $n]);
            case 'sector-segment':
                $radius = $n;
                $sector = M_PI * $radius ** 2 / 4;
                $triangle = $radius ** 2 / 2;
                $value = $mode === 0 ? $sector : ($mode === 1 ? $sector - $triangle : M_PI * $radius ** 2 - $sector);
                $request = ['a 90° sector', 'a minor segment with central angle 90°', 'the circle outside a 90° sector'][$mode];

                return self::numeric("A circle has radius {$radius} cm. Find the area of {$request}, in cm² to 2 decimals. Use calculator π.", $value,
                    "Full circle area is π·{$radius}². The 90° sector is one quarter: ".$f($sector).' cm². '.['That is the requested area.', 'Subtract the right triangle area r²/2 = '.$f($triangle).' to obtain '.$f($value).' cm².', 'Subtract that sector from the full circle to obtain '.$f($value).' cm².'][$mode], $number, [$mode === 0 ? $sector - $triangle : $sector, $triangle, 2 * M_PI * $radius]);
            default:
                throw new InvalidArgumentException('Unknown Grade 10 topic: '.$key);
        }
    }

    private static function format(float $value, int $precision = 2): string
    {
        $formatted = rtrim(rtrim(number_format($value, $precision, '.', ''), '0'), '.');

        return $formatted === '-0' ? '0' : $formatted;
    }

    private static function point(int $x, int $y): string
    {
        return "({$x}, {$y})";
    }

    /** @param list<float|int> $distractors
     * @return array{prompt: string, answer: string, options: list<string>, explanation: string}
     */
    private static function numeric(string $prompt, float $value, string $explanation, int $number, array $distractors = [], int $precision = 2): array
    {
        $answer = self::format($value, $precision);
        $options = [$answer];
        foreach ([...$distractors, $value * 2, $value / 2, $value + 1, $value - 1, $value + 2, $value - 2] as $wrong) {
            $label = self::format($wrong, $precision);
            if (! in_array($label, $options, true)) {
                $options[] = $label;
            }
            if (count($options) === 4) {
                break;
            }
        }

        return self::choice($prompt, $answer, $options, $explanation, $number);
    }

    /** @param list<string> $options
     * @return array{prompt: string, answer: string, options: list<string>, explanation: string}
     */
    private static function choice(string $prompt, string $answer, array $options, string $explanation, int $number): array
    {
        $offset = $number % 4;
        $options = [...array_slice($options, $offset), ...array_slice($options, 0, $offset)];

        return compact('prompt', 'answer', 'options', 'explanation');
    }
}
