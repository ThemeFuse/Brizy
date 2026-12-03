import { Obj, Str } from "@brizy/readers";
import { isT } from "fp-utilities";

const GLOBAL_BLOCK = "global_block";

// Items written before typed dependencies are bare uids.
const readGlobalBlockUid = (dependency: unknown): string | undefined => {
  if (Str.is(dependency)) {
    return dependency || undefined;
  }

  const item = Obj.readNoArray(dependency);
  const identifier = item?.type === GLOBAL_BLOCK ? item.identifier : undefined;

  return Str.is(identifier) && identifier ? identifier : undefined;
};

// WP stores the old shape: the uids of the global blocks an entity references.
export const toWpDependencies = (dependencies: Array<unknown>): Array<string> =>
  Array.from(new Set(dependencies.map(readGlobalBlockUid).filter(isT)));
