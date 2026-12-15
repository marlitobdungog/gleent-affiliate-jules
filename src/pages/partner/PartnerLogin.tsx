import { useEffect, useState, type FormEvent } from "react"
import { Link, useNavigate, useSearchParams } from "react-router-dom"
import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { useAuth } from "@/hooks/useAuth"
import { partnerAuthApi } from "@/services/api"
import { PartnerAuthCard, PartnerAuthFeedback, partnerAuthError } from "./PartnerAuthCard"

export function PartnerLogin() {
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()
  const { user, isLoading, login, logout } = useAuth()
  const [email, setEmail] = useState("")
  const [password, setPassword] = useState("")
  const [error, setError] = useState("")
  const [submitting, setSubmitting] = useState(false)
  const notice = searchParams.get("verified") === "1" ? "Email verified. Sign in to continue."
    : searchParams.get("verify") === "signin" ? "Sign in to the account you’re verifying, then reopen the email link."
      : searchParams.get("reset") === "1" ? "Password changed. Sign in with your new password." : undefined

  useEffect(() => {
    if (isLoading) return
    if (user?.role === "partner") navigate("/partner/dashboard", { replace: true })
    if (user?.role === "admin") navigate("/admin/dashboard", { replace: true })
  }, [isLoading, navigate, user])

  async function handleLogin(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setError("")
    setSubmitting(true)
    try {
      const response = await partnerAuthApi.login({ email, password })
      if (response.portal_access) {
        login(response.user)
        navigate("/partner/dashboard", { replace: true })
      } else {
        logout()
        navigate("/partner/register", { replace: true })
      }
    } catch (error) {
      setError(partnerAuthError(error, "Sign-in failed. Try again."))
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <PartnerAuthCard title="Sign in to Gleent Affiliate">
      <form onSubmit={handleLogin} className="grid gap-4">
        <PartnerAuthFeedback error={error} message={notice} />
        <div className="grid gap-2">
          <Label htmlFor="partner-email">Email</Label>
          <Input id="partner-email" type="email" autoComplete="email" required maxLength={255} value={email} onChange={(event) => setEmail(event.target.value)} />
        </div>
        <div className="grid gap-2">
          <Label htmlFor="partner-password">Password</Label>
          <Input id="partner-password" type="password" autoComplete="current-password" required maxLength={72} value={password} onChange={(event) => setPassword(event.target.value)} />
        </div>
        <Button type="submit" disabled={submitting || isLoading}>{submitting ? "Signing in…" : "Sign in"}</Button>
        <Link to="/partner/forgot-password" className="text-center text-sm font-medium text-primary hover:underline">Forgot password?</Link>
        <p className="text-center text-sm">New to Gleent Affiliate? <Link to="/partner/register" className="font-medium text-primary hover:underline">Create an account</Link></p>
      </form>
    </PartnerAuthCard>
  )
}

export default PartnerLogin
