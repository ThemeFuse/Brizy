import { toWpDependencies } from "../dependencies";

describe("toWpDependencies", () => {
  it.each<{ case: string; input: Array<unknown>; expected: Array<string> }>([
    { case: "an empty list", input: [], expected: [] },
    {
      case: "a typed list keeps only the global block uids",
      input: [
        { type: "global_block", identifier: "gb-1" },
        { type: "entity", identifier: "/page/161" },
        { type: "post_loop", queryMap: "count=3&type=posts" },
        { type: "bread_crumbs" },
        { type: "symbol", identifier: "symbol-1" },
        { type: "global_block", identifier: "gb-2" }
      ],
      expected: ["gb-1", "gb-2"]
    },
    {
      case: "a list without global blocks",
      input: [{ type: "entity", identifier: "/page/161" }],
      expected: []
    },
    {
      case: "duplicate uids",
      input: [
        { type: "global_block", identifier: "gb-1" },
        { type: "global_block", identifier: "gb-1" }
      ],
      expected: ["gb-1"]
    },
    {
      case: "legacy bare uids next to typed items",
      input: ["gb-1", { type: "global_block", identifier: "gb-2" }],
      expected: ["gb-1", "gb-2"]
    },
    {
      case: "malformed items",
      input: [
        "",
        null,
        42,
        [],
        { type: "global_block" },
        { type: "global_block", identifier: "" },
        { type: "global_block", identifier: 7 }
      ],
      expected: []
    }
  ])("$case", ({ input, expected }) => {
    expect(toWpDependencies(input)).toEqual(expected);
  });
});
