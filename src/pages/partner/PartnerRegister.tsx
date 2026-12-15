import { useEffect, useState, type FormEvent } from "react"
import { Link, useNavigate } from "react-router-dom"
import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { useAuth } from "@/hooks/useAuth"
import { authApi, partnerAuthApi } from "@/services/api"
import { PartnerAuthCard, PartnerAuthFeedback, partnerAuthError } from "./PartnerAuthCard"

type Account = {
  email: string
  verified: boolean
  portal_access: boolean
  partner_status: string | null
  application_status: string | null
}

export function PartnerRegister() {
  const navigate = useNavigate()
  const { user, isLoading, login, logout } = useAuth()
  const [account, setAccount] = useState<Account | null>(null)
  const [checkingAccount, setCheckingAccount] = useState(true)
  const [accountError, setAccountError] = useState("")
  const [error, setError] = useState("")
  const [message, setMessage] = useState("")
  const [submitting, setSubmitting] = useState(false)

  useEffect(() => {
    if (isLoading) return
    if (user?.role === "admin") {
      navigate("/admin/dashboard", { replace: true })
      return
    }
    if (user?.role === "partner") {
      navigate("/partner/dashboard", { replace: true })
      return
    }

    let active = true
    partnerAuthApi.account()
      .then(async (current: Account | null) => {
        if (!active) return
        if (current?.portal_access) {
          const partner = await authApi.me()
          if (active) login(partner)
        } else {
          setAccount(current)
        }
      })
      .catch((error) => {
        if (active) setAccountError(partnerAuthError(error, "Could not load your account. Refresh to try again."))
      })
      .finally(() => {
        if (active) setCheckingAccount(false)
      })

    return () => { active = false }
  }, [isLoading, user, navigate, login])

  async function perform(action: () => Promise<void>) {
    setSubmitting(true)
    setError("")
    setMessage("")
    try {
      await action()
    } catch (error) {
      setError(partnerAuthError(error, "Could not complete the request. Try again."))
    } finally {
      setSubmitting(false)
    }
  }

  function createAccount(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const fields = new FormData(event.currentTarget)
    void perform(async () => {
      const response = await partnerAuthApi.register({
        name: String(fields.get("name")),
        email: String(fields.get("email")),
        password: String(fields.get("password")),
        password_confirmation: String(fields.get("password_confirmation")),
      })
      const current = await partnerAuthApi.account()
      if (current) setAccount(current)
      setMessage(response.message)
    })
  }

  function submitApplication(event: FormEvent<HTMLFormElement>, current: Account) {
    event.preventDefault()
    const fields = new FormData(event.currentTarget)
    void perform(async () => {
      await partnerAuthApi.submitApplication({ company_name: String(fields.get("company_name")), phone: String(fields.get("phone")) })
      setAccount({ ...current, application_status: "submitted" })
    })
  }

  if (checkingAccount || accountError) {
    return (
      <PartnerAuthCard title="Partner application">
        <PartnerAuthFeedback error={accountError} message={checkingAccount ? "Loading your account…" : undefined} />
      </PartnerAuthCard>
    )
  }

  if (!account) {
    return (
      <PartnerAuthCard title="Create a partner account" description="Verify your email before applying to the program.">
        <form onSubmit={createAccount} className="grid gap-4">
          <PartnerAuthFeedback error={error} message={message} />
          {!message && (
            <>
              <div className="grid gap-2">
                <Label htmlFor="name">Name</Label>
                <Input id="name" name="name" autoComplete="name" maxLength={255} required />
              </div>
              <div className="grid gap-2">
                <Label htmlFor="email">Email</Label>
                <Input id="email" name="email" type="email" autoComplete="email" maxLength={255} required />
              </div>
              <div className="grid gap-2">
                <Label htmlFor="password">Password</Label>
                <Input id="password" name="password" type="password" autoComplete="new-password" minLength={12} maxLength={72} aria-describedby="partner-password-length" required />
                <p id="partner-password-length" className="text-xs text-muted-foreground">Use at least 12 characters.</p>
              </div>
              <div className="grid gap-2">
                <Label htmlFor="password_confirmation">Confirm password</Label>
                <Input id="password_confirmation" name="password_confirmation" type="password" autoComplete="new-password" minLength={12} maxLength={72} required />
              </div>
              <Button type="submit" disabled={submitting}>{submitting ? "Creating account…" : "Create account"}</Button>
            </>
          )}
          <Link to="/partner/login" className="text-center text-sm font-medium text-primary hover:underline">Sign in</Link>
        </form>
      </PartnerAuthCard>
    )
  }

  const submitted = account.application_status && account.application_status !== "needs_more_info"
  const title = !account.verified
    ? "Verify your email"
    : account.partner_status || account.application_status === "approved"
      ? "Partner access unavailable"
      : account.application_status === "rejected"
        ? "Application declined"
        : submitted ? "Application under review" : "Apply to the program"

  return (
    <PartnerAuthCard title={title} description={!account.verified ? "Open the verification link in this browser, where you’re signed in." : undefined}>
      <div className="grid gap-4">
        <p className="text-sm text-muted-foreground">{account.email}</p>
        <PartnerAuthFeedback error={error} message={message} />
        {!account.verified ? (
          <Button type="button" disabled={submitting} onClick={() => void perform(async () => {
            const response = await partnerAuthApi.resendVerification()
            setMessage(response.message)
          })}>Resend verification email</Button>
        ) : !account.partner_status && !submitted ? (
          <form onSubmit={(event) => submitApplication(event, account)} className="grid gap-4">
            {account.application_status === "needs_more_info" && <p className="text-sm text-muted-foreground">Update your details and resubmit your application.</p>}
            <div className="grid gap-2">
              <Label htmlFor="company_name">Company (optional)</Label>
              <Input id="company_name" name="company_name" autoComplete="organization" maxLength={255} />
            </div>
            <div className="grid gap-2">
              <Label htmlFor="phone">Phone (optional)</Label>
              <Input id="phone" name="phone" type="tel" autoComplete="tel" maxLength={20} />
            </div>
            <Button type="submit" disabled={submitting}>{submitting ? "Submitting…" : "Submit application"}</Button>
          </form>
        ) : submitted && !["approved", "rejected"].includes(account.application_status ?? "") ? (
          <p className="text-sm text-muted-foreground">You can access the partner portal after an administrator approves your application.</p>
        ) : null}
        <Button type="button" variant="ghost" disabled={submitting} onClick={() => void perform(async () => {
          await authApi.logout()
          logout()
          navigate("/partner/login")
        })}>Sign out</Button>
      </div>
    </PartnerAuthCard>
  )
}

export default PartnerRegister
