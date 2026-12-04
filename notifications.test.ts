import { providerFromTokenType } from "../../lib/push";

describe("providerFromTokenType", () => {
  it("maps native token types to push providers", () => {
    expect(providerFromTokenType("fcm")).toBe("fcm");
    expect(providerFromTokenType("apns")).toBe("apns");
    expect(providerFromTokenType("expo")).toBeNull();
  });
});
